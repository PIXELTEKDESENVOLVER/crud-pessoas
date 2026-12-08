# Etapa 1a: banco e relógio. Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A mesma API roda com SQLite (local e nos testes) e com MySQL 8.4 (Docker), com datas
geradas no PHP por um relógio injetável, ordenação sem acento, seed de demonstração e suíte HTTP
isolada do banco de demonstração.

**Architecture:**
- `Config::banco()` devolve uma `ConfiguracaoBanco`. `Connection::create()` monta o PDO do driver
  pedido. `Esquema::aplicar()` cria as tabelas a partir do arquivo do driver.
- O repositório deixa de usar SQL exclusivo do SQLite (`COLLATE NOCASE` e `strftime`). Ele grava
  `nome_busca` e as datas que vêm de um `Relogio`.
- A suíte HTTP sobe a própria API (`php -S`) com um SQLite temporário.

**Tech Stack:** PHP 8.3 (PDO sqlite/mysql), MySQL 8.4, Docker Compose. Sem Composer.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md`, seções 2, 5.1, 5.6 e a linha
"1a" da seção 6.

## Global Constraints

- Sem framework, sem Composer, sem npm com dependências. Só PHP 8.3, PDO e o autoload próprio
  (`backend/src/autoload.php`, `App\` → `src/`).
- `DB_DRIVER` = `sqlite` (padrão) ou `mysql`.
  - SQLite: `DB_PATH`.
  - MySQL: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
- Datas e horas geradas no PHP, nunca por função do banco. `criado_em`/`atualizado_em` em UTC,
  no formato `YYYY-MM-DDTHH:MM:SSZ`, gravados como texto (`VARCHAR(20)` no MySQL).
- Fuso da clínica: `America/Sao_Paulo`, explícito no relógio. O `php.ini` continua em UTC.
- `RELOGIO_FIXO` só vale quando `APP_ENV=teste`.
- Busca e ordenação por nome usam `nome_busca`: minúsculas, sem acento e com espaços simples.
- Dados existentes são descartados. Não há migração: o README manda apagar `backend/var/` ou
  rodar `docker compose down -v`.
- Testes no estilo do projeto: funções `teste*(): int` que devolvem o número de casos, e
  `afirmar`/`afirmarIgual`/`capturar` de `backend/tests/assertivas.php`. Sem PHPUnit.
- `docker compose up --build` num clone limpo sobe banco, API, site e seed.
- O contrato do repositório roda também contra o MySQL, num serviço do compose (obrigatório).
- Comentários e nomes em português, como no resto do projeto.

## Review Focus

1. **Banco local antigo, sem a coluna `nome_busca`** (`backend/var/pessoas.sqlite` de antes).
   Esperado: `init-db.php` para com uma mensagem clara mandando apagar `backend/var/`, em vez de
   a API dar 500 depois. Teste na Task 4.
2. **Nomes com acento e caixa misturada na ordenação** ("Álvaro", "ana", "Bruno", "Érica").
   Esperado: ordem alfabética "natural" nos dois bancos. É um caso de contrato na Task 5, que
   roda no SQLite, no dublê e no MySQL.
3. **Container reiniciado.** Esperado: o seed não duplica pessoas. Teste na Task 6.
4. **`RELOGIO_FIXO` definido fora de `APP_ENV=teste`.** Esperado: é ignorado e vale o relógio do
   sistema. Teste na Task 3.
5. **MySQL ainda subindo quando o backend inicia.** Esperado: `init-db.php` tenta de novo por até
   30 s e depois falha com mensagem clara. A verificação é manual no Docker, na Task 8.

---

### Task 1: Relógio injetável

**Files:**
- Create: `backend/src/Tempo/Relogio.php`
- Create: `backend/src/Tempo/RelogioDoSistema.php`
- Create: `backend/src/Tempo/RelogioFixo.php`
- Create: `backend/tests/grupos/relogio.php`
- Modify: `backend/tests/unidade.php` (registrar o grupo `relógio` => `testeRelogio`)

**Interfaces:**
- Produces:
  - `interface App\Tempo\Relogio { public function agora(): DateTimeImmutable; }`
  - `final class RelogioDoSistema implements Relogio`: o `agora()` devolve a hora atual em
    `America/Sao_Paulo`. A constante `RelogioDoSistema::FUSO = 'America/Sao_Paulo'`.
  - `final class RelogioFixo implements Relogio`: `__construct(DateTimeImmutable $momento)`, e
    o `agora()` devolve sempre o mesmo momento.
  - `public static function RelogioDoSistema::carimboUtc(DateTimeImmutable $m): string` devolve
    `$m->setTimezone(UTC)->format('Y-m-d\TH:i:s\Z')`.

- [ ] **Step 1: Write the failing test** em `tests/grupos/relogio.php`, `function testeRelogio(): int`:
  - `(new RelogioFixo(new DateTimeImmutable('2026-12-07 09:30:00', new DateTimeZone('America/Sao_Paulo'))))->agora()->format('Y-m-d H:i')` é igual a `'2026-12-07 09:30'`;
  - duas chamadas de `agora()` no relógio fixo são iguais (`==`);
  - `(new RelogioDoSistema())->agora()->getTimezone()->getName()` é igual a `'America/Sao_Paulo'`;
  - `RelogioDoSistema::carimboUtc(new DateTimeImmutable('2026-12-07 21:30:00', new DateTimeZone('America/Sao_Paulo')))` é igual a `'2026-12-08T00:30:00Z'`.
- [ ] **Step 2: Run** `php tests/unidade.php` (em `backend/`). Expected: `FALHA relógio` (classe inexistente).
- [ ] **Step 3: Implement** as três classes acima.
- [ ] **Step 4: Run** `php tests/unidade.php`. Expected: `ok    relógio (4 casos)` e 0 falha(s).
- [ ] **Step 5: Commit** `git add backend/src/Tempo backend/tests/grupos/relogio.php backend/tests/unidade.php && git commit -m "Relógio injetável com fuso da clínica"`

### Task 2: Normalização de nome para busca

**Files:**
- Create: `backend/src/Domain/NomeBusca.php`
- Create: `backend/tests/grupos/nomeBusca.php`
- Modify: `backend/tests/unidade.php` (registrar `nome de busca` => `testeNomeBusca`)

**Interfaces:**
- Produces: `final class App\Domain\NomeBusca { public static function de(string $nome): string; }`.
  - Converte para minúsculas com `mb_strtolower`.
  - Tira os acentos com `strtr` e uma tabela explícita: á à â ã ä é è ê ë í ì î ï ó ò ô õ ö ú ù
    û ü ç ñ e as maiúsculas equivalentes.
  - Junta espaços repetidos e faz `trim`.
  - Não usa `intl` nem `iconv`, que não existem igual em todas as imagens.

- [ ] **Step 1: Write the failing test** `testeNomeBusca(): int`:
  - `NomeBusca::de('José da Silva')` é igual a `'jose da silva'`;
  - `NomeBusca::de('  ÁLVARO   Çapé ')` é igual a `'alvaro cape'`;
  - `NomeBusca::de("D'Ávila-Ñuñez")` é igual a `"d'avila-nunez"`;
  - `NomeBusca::de('')` é igual a `''`.
- [ ] **Step 2: Run** `php tests/unidade.php`. Expected: `FALHA nome de busca`.
- [ ] **Step 3: Implement** `NomeBusca::de`.
- [ ] **Step 4: Run** `php tests/unidade.php`. Expected: `ok    nome de busca (4 casos)`.
- [ ] **Step 5: Commit** `git commit -m "Nome normalizado para busca e ordenação sem acento"`

### Task 3: Configuração do banco, do relógio e da conexão

**Files:**
- Create: `backend/src/Database/ConfiguracaoBanco.php`
- Modify: `backend/src/Config/Config.php` (novos `banco()` e `relogio()`; `dbPath()` sai)
- Modify: `backend/src/Database/Connection.php`
- Create: `backend/tests/grupos/configuracao.php`
- Modify: `backend/tests/unidade.php` (registrar `configuração` => `testeConfiguracao`)

**Interfaces:**
- Consumes: `Relogio`, `RelogioDoSistema` e `RelogioFixo` (Task 1).
- Produces:
  - `final class App\Database\ConfiguracaoBanco`, com propriedades `public readonly`: `string $driver`,
    `string $caminho` (SQLite), `string $host`, `int $porta`, `string $nome`, `string $usuario`
    e `string $senha`. Construtores nomeados:
    - `ConfiguracaoBanco::sqlite(string $caminho): self`
    - `ConfiguracaoBanco::mysql(string $host, int $porta, string $nome, string $usuario, string $senha): self`
  - `Config::banco(): ConfiguracaoBanco`.
    - `DB_DRIVER` vazio ou ausente vale `sqlite`, com `DB_PATH` padrão
      `backend/var/clinica.sqlite`.
    - `mysql` exige `DB_HOST`/`DB_NAME`/`DB_USER`, com `DB_PORT` padrão `3306` e
      `DB_PASSWORD` padrão `''`.
    - Driver desconhecido lança `InvalidArgumentException('DB_DRIVER desconhecido: <valor>.')`.
  - `Config::relogio(): Relogio`. Devolve `RelogioFixo` só quando `APP_ENV === 'teste'` **e**
    `RELOGIO_FIXO` não está vazio. O valor é interpretado como `new DateTimeImmutable($valor,
    new DateTimeZone('America/Sao_Paulo'))`. Em qualquer outro caso, devolve `RelogioDoSistema`.
  - `Connection::create(ConfiguracaoBanco $config): PDO`. Mantém as opções atuais:
    `ERRMODE_EXCEPTION`, `FETCH_ASSOC` e `EMULATE_PREPARES=false`.
    - SQLite: `PRAGMA foreign_keys = ON` e `busy_timeout = 5000`.
    - MySQL: DSN `mysql:host=…;port=…;dbname=…;charset=utf8mb4` e, depois de conectar,
      `SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'`.

- [ ] **Step 1: Write the failing test** `testeConfiguracao(): int`. Use
  `putenv('NOME=valor')`/`putenv('NOME')` e restaure no fim. Casos:
  - sem `DB_DRIVER`, `Config::banco()->driver` é `'sqlite'` e o `caminho` termina em
    `'var/clinica.sqlite'`;
  - com `DB_DRIVER=mysql`, `DB_HOST=db`, `DB_NAME=clinica`, `DB_USER=u` e `DB_PASSWORD=s`, o
    resultado tem `[driver, host, porta, nome, usuario, senha]` igual a
    `['mysql','db',3306,'clinica','u','s']`;
  - `DB_DRIVER=oracle` faz `capturar(fn () => Config::banco())` devolver
    `InvalidArgumentException`;
  - com `APP_ENV=teste` e `RELOGIO_FIXO=2026-12-07 10:00`,
    `Config::relogio()->agora()->format('Y-m-d H:i')` é `'2026-12-07 10:00'`;
  - com `RELOGIO_FIXO=2026-12-07 10:00` e **sem** `APP_ENV`, `Config::relogio()` é instância de
    `RelogioDoSistema` (Review Focus 4);
  - `Connection::create(ConfiguracaoBanco::sqlite(':memory:'))->query('PRAGMA foreign_keys')->fetchColumn()`
    é `1`.
- [ ] **Step 2: Run** `php tests/unidade.php`. Expected: `FALHA configuração`.
- [ ] **Step 3: Implement** `ConfiguracaoBanco`, `Config::banco()`, `Config::relogio()` e o novo
  `Connection::create()`. Remova `Config::dbPath()`. O `Bootstrap` e o `init-db.php` só compilam
  de novo nas Tasks 4 e 5: até lá, ajuste o `Bootstrap` para
  `Connection::create(Config::banco())`.
- [ ] **Step 4: Run** `php tests/unidade.php`. Expected: `ok    configuração (6 casos)` e todos os
  outros grupos `ok`.
- [ ] **Step 5: Commit** `git commit -m "Configuração de banco (sqlite/mysql) e relógio por ambiente"`

### Task 4: Esquemas por driver e aplicação do esquema

**Files:**
- Delete: `backend/database/schema.sql`
- Create: `backend/database/schema.sqlite.sql`
- Create: `backend/database/schema.mysql.sql`
- Create: `backend/src/Database/Esquema.php`
- Modify: `backend/bin/init-db.php`
- Modify: `backend/tests/unidade.php` (`bancoEmMemoria()` passa a usar `Esquema::aplicar`)
- Create: `backend/tests/grupos/esquema.php`, registrado como `esquema` => `testeEsquema`

**Interfaces:**
- Consumes: `ConfiguracaoBanco` e `Connection::create` (Task 3).
- Produces:
  - `final class App\Database\Esquema` com:
    - `public static function aplicar(PDO $pdo, string $driver): void`. Lê
      `database/schema.<driver>.sql`, separa os comandos por `;` no fim da linha, executa cada
      um e depois chama `verificar()`.
    - `public static function verificar(PDO $pdo): void`. Faz `SELECT nome_busca FROM pessoas
      LIMIT 0`. Se falhar, lança `RuntimeException` com a mensagem exata:
      `'Banco antigo sem a coluna nome_busca: apague backend/var/ (local) ou rode docker compose down -v.'`
- Tabela `pessoas`, a mesma nos dois arquivos, sem `DEFAULT` de data:
  - `id`: `INTEGER PRIMARY KEY AUTOINCREMENT` no SQLite, `INT AUTO_INCREMENT PRIMARY KEY` no MySQL;
  - `nome` e `nome_busca`: `TEXT`, ou `VARCHAR(120)` no MySQL;
  - `cpf`: `CHAR(11) NOT NULL`, com `UNIQUE` nomeado `uk_pessoas_cpf` (no SQLite,
    `CREATE UNIQUE INDEX IF NOT EXISTS uk_pessoas_cpf ON pessoas (cpf)`);
  - `rg`: `VARCHAR(20)`;
  - `nome_genitora`: `VARCHAR(120)`;
  - `criado_em` e `atualizado_em`: `VARCHAR(20) NOT NULL`;
  - índice `idx_pessoas_nome_busca`.
  - No MySQL, a tabela leva `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci`
    e o índice vai dentro do `CREATE TABLE`, para o script continuar idempotente.
- `init-db.php`:
  - tenta `Connection::create(Config::banco())` até 15 vezes, com 2 s entre as tentativas
    (Review Focus 5);
  - depois chama `Esquema::aplicar`;
  - em erro, escreve em `STDERR` e sai com `exit(1)`;
  - no SQLite, mantém a criação do diretório.

- [ ] **Step 1: Write the failing test** `testeEsquema(): int`:
  - aplicar duas vezes no mesmo `sqlite::memory:` não lança erro (idempotente);
  - depois de aplicar, inserir duas linhas com o mesmo `cpf` lança `PDOException` de código
    `'23000'` cuja mensagem contém `cpf`;
  - num `sqlite::memory:` com a tabela antiga (`CREATE TABLE pessoas (id INTEGER PRIMARY KEY,
    nome TEXT)`), `capturar(fn () => Esquema::verificar($pdo))` devolve `RuntimeException`
    cuja mensagem contém `apague backend/var/` (Review Focus 1).
- [ ] **Step 2: Run** `php tests/unidade.php`. Expected: `FALHA esquema`.
- [ ] **Step 3: Implement** os dois arquivos `.sql`, `Esquema` e o novo `init-db.php`. Troque o
  `bancoEmMemoria()` para `Esquema::aplicar($pdo, 'sqlite')`.
- [ ] **Step 4: Run** `php tests/unidade.php`. Expected: `ok    esquema (3 casos)`. Os contratos
  ainda podem falhar por causa do `INSERT` sem datas: isso se resolve na Task 5. Anote e siga.
- [ ] **Step 5: Commit** `git commit -m "Esquemas SQLite e MySQL com verificação de banco antigo"`

### Task 5: Repositório portátil com relógio e nome de busca

**Files:**
- Modify: `backend/src/Repository/PdoPessoaRepository.php`
- Modify: `backend/tests/repositorioEmMemoria.php`
- Modify: `backend/tests/contrato.php`
- Modify: `backend/tests/unidade.php`
- Modify: `backend/tests/grupos/servico.php` e `backend/tests/grupos/erros.php` (construtores novos)
- Modify: `backend/src/Bootstrap.php`

**Interfaces:**
- Consumes: `Relogio`, `RelogioFixo` e `RelogioDoSistema::carimboUtc` (Task 1);
  `NomeBusca::de` (Task 2); `Esquema` (Task 4).
- Produces:
  - `PdoPessoaRepository::__construct(PDO $pdo, Relogio $relogio)`.
    - `criar` grava `nome_busca = NomeBusca::de(nome)` e `criado_em = atualizado_em =
      carimboUtc($relogio->agora())`.
    - `atualizar` grava `nome_busca` e `atualizado_em` e não toca em `criado_em`.
    - `todos()` faz `ORDER BY nome_busca, id`.
    - Não sobra `strftime` nem `COLLATE`.
  - `PessoaRepositoryEmMemoria::__construct(Relogio $relogio)`, com as mesmas regras e
    ordenação por `NomeBusca::de(nome)` e depois por id.
  - `contrato(PessoaRepository $repositorio, string $onde, RelogioFixo $relogio): int`. O relógio
    é o mesmo injetado no repositório.
  - `Bootstrap::pessoaService()` monta `new PdoPessoaRepository(Connection::create(Config::banco()), Config::relogio())`.

- [ ] **Step 1: Write the failing test.** Em `contrato.php`, troque o caso de formato ISO por:
  - `$maria->criadoEm()` é igual a `RelogioDoSistema::carimboUtc($relogio->agora())`.

  E troque o caso de ordenação por:
  - depois de criar "Zeca Prado", "ana Clara", "Álvaro Reis" e "Érica Melo", `todos()` devolve,
    pela ordem dos nomes, `['Álvaro Reis', 'ana Clara', 'Érica Melo', 'Maria da Silva', 'Zeca Prado']`
    (Review Focus 2).

  Use CPFs válidos inéditos. O CPF de "Érica Melo" precisa ser de **outra** pessoa no caso
  "CPF repetido": ajuste os CPFs para o caso continuar válido. No `unidade.php`, passe
  `new RelogioFixo(new DateTimeImmutable('2026-12-07 10:00:00', new DateTimeZone('America/Sao_Paulo')))`
  aos dois contratos.
- [ ] **Step 2: Run** `php tests/unidade.php`. Expected: FALHA nos dois contratos.
- [ ] **Step 3: Implement** o repositório, o dublê e o `Bootstrap`. Atualize as chamadas de
  construtor em `servico.php` e `erros.php`.
- [ ] **Step 4: Run** `php tests/unidade.php`. Expected: todos os grupos `ok`, 0 falha(s).
- [ ] **Step 5: Run** `grep -rn "strftime\|COLLATE" backend/src`. Expected: nenhuma linha.
- [ ] **Step 6: Commit** `git commit -m "Repositório portátil: datas do relógio e ordenação por nome_busca"`

### Task 6: Seed de demonstração

**Files:**
- Create: `backend/src/Database/Semeador.php`
- Create: `backend/bin/seed.php`
- Create: `backend/tests/grupos/semeador.php`, registrado como `semeador` => `testeSemeador`

**Interfaces:**
- Consumes: `PessoaRepository` e `Pessoa`/`Cpf` (já existem); `RelogioFixo` e o dublê (Task 5).
- Produces:
  - `final class App\Database\Semeador`:
    - `__construct(PessoaRepository $pessoas)`;
    - `public function semear(): int`. Se `todos()` não estiver vazio, devolve `0` e não grava
      nada. Senão, cria as pessoas fictícias e devolve quantas criou.
  - Dados fixos, sempre com CPF válido: 6 pessoas, entre elas "José Ávila" (nome com acento).
    Use estes CPFs, todos válidos: `52998224725`, `11144477735`, `12345678909`,
    `39053344705`, `98765432100` e `74682489070`. Os RGs e os nomes das mães são inventados.
  - `bin/seed.php`:
    - não faz nada (exit 0) quando `getenv('SEED') === '0'`;
    - senão, monta `PdoPessoaRepository(Connection::create(Config::banco()), Config::relogio())`;
    - roda `semear()` e escreve `[seed] N pessoa(s) criada(s)` em `STDOUT`.

- [ ] **Step 1: Write the failing test** `testeSemeador(): int`, com o dublê e um `RelogioFixo`:
  - a primeira chamada de `semear()` devolve `6`, e `count(todos())` é `6`;
  - a segunda chamada devolve `0`, e `count(todos())` continua `6` (Review Focus 3);
  - num repositório que já tem 1 pessoa, `semear()` devolve `0`.
- [ ] **Step 2: Run** `php tests/unidade.php`. Expected: `FALHA semeador`.
- [ ] **Step 3: Implement** `Semeador` e `bin/seed.php`.
- [ ] **Step 4: Run** `php tests/unidade.php`. Expected: `ok    semeador (5 casos)`.
- [ ] **Step 5: Verify locally:**
  - apague `backend/var/`;
  - rode `php bin/init-db.php && php bin/seed.php` e depois `php bin/seed.php` de novo.

  Expected: `[seed] 6 pessoa(s) criada(s)` e depois `[seed] 0 pessoa(s) criada(s)`.
- [ ] **Step 6: Commit** `git commit -m "Seed de demonstração idempotente"`

### Task 7: Suíte HTTP isolada

**Files:**
- Create: `backend/tests/rodarIsolado.php`
- Modify: `backend/tests/rodar.php` (o comentário de cabeçalho diz que o caminho normal é o
  `rodarIsolado.php`)

**Interfaces:**
- Produces: `php backend/tests/rodarIsolado.php`, que funciona no Windows e no container
  `php:8.3-cli`. O script:
  1. cria um SQLite temporário com `tempnam(sys_get_temp_dir(), 'clinica-teste-')`;
  2. aplica o esquema;
  3. sobe `PHP_BINARY -S 127.0.0.1:<porta livre a partir de 8099> -t backend/public backend/public/index.php`
     com `proc_open`, usando um **array** de comando (sem shell) e o ambiente
     `DB_DRIVER=sqlite`, `DB_PATH=<temp>`, `APP_ENV=teste`,
     `RELOGIO_FIXO=2026-12-07 10:00:00` e `CORS_ALLOWED_ORIGINS=http://localhost:8080`;
  4. espera `/health` responder 200 por até 10 s;
  5. roda `rodar.php` como processo filho, com `APP_URL` apontando para o servidor;
  6. sempre, num `finally`: `proc_terminate` e apaga o temporário;
  7. sai com o código de saída do `rodar.php`.

- [ ] **Step 1: Run** `php tests/rodarIsolado.php` (sem nenhum servidor no ar).
  Expected: falha, porque o arquivo não existe.
- [ ] **Step 2: Implement** `rodarIsolado.php`.
- [ ] **Step 3: Run** `php tests/rodarIsolado.php`. Expected: `16 testes, 54 casos, 0 falha(s)`.
- [ ] **Step 4: Run** de novo e confira que nenhum `clinica-teste-*` ficou em `sys_get_temp_dir()`.
- [ ] **Step 5: Commit** `git commit -m "Suíte HTTP roda contra uma API própria com banco temporário"`

### Task 8: Docker com MySQL

> Precisa do Docker Desktop instalado. Se não estiver, pare aqui e peça ao usuário.

**Files:**
- Modify: `backend/Dockerfile` (`RUN docker-php-ext-install pdo_mysql`)
- Modify: `backend/docker/entrypoint.sh`
- Modify: `docker-compose.yml`
- Create: `backend/tests/unidadeMysql.php`

**Interfaces:**
- Consumes: `Esquema`, `Connection`, `ConfiguracaoBanco` e `contrato()` (Tasks 3 a 5).
- Produces:
  - `entrypoint.sh`:
    - no SQLite, mantém o `mkdir`, o `touch` e o `chown` do diretório do banco;
    - em seguida, `php bin/init-db.php` e, a não ser que `SEED=0`, `php bin/seed.php`;
    - por fim, entrega o processo ao Apache.
  - `docker-compose.yml`:
    - **`db`**: `mysql:8.4`, com `MYSQL_DATABASE=clinica`, `MYSQL_USER=clinica`,
      `MYSQL_PASSWORD=clinica` e `MYSQL_ROOT_PASSWORD=root`. Volume `db-data`. `healthcheck`
      com `mysqladmin ping -h 127.0.0.1 -uroot -proot` (intervalo 5 s, 20 tentativas). Sem
      porta exposta.
    - **`backend`**: `DB_DRIVER=mysql`, `DB_HOST=db`, `DB_NAME=clinica`, `DB_USER=clinica`,
      `DB_PASSWORD=clinica` e `SEED=1`, com `depends_on: db: service_healthy`. O volume
      `backend-data` e o `DB_PATH` saem.
    - **`testes`**: `command: php /app/tests/rodarIsolado.php`, sem `depends_on`.
    - **`unidade-mysql`** (profile `testes`): `build: ./backend`, `entrypoint: ["php",
      "/var/www/html/tests/unidadeMysql.php"]`, com `DB_HOST=db`, `DB_USER=root`,
      `DB_PASSWORD=root` e `depends_on: db: service_healthy`.
  - `tests/unidadeMysql.php`:
    - faz `CREATE DATABASE IF NOT EXISTS clinica_teste`, conecta nele e dá `DROP TABLE IF
      EXISTS pessoas`;
    - aplica o esquema `mysql` e roda
      `contrato(new PdoPessoaRepository($pdo, $relogio), 'mysql', $relogio)`;
    - imprime no formato do `unidade.php` e sai `0` ou `1`.

- [ ] **Step 1: Implement** os quatro arquivos.
- [ ] **Step 2: Run** `docker compose down -v; docker compose up --build -d` e depois
  `curl -s http://localhost:8081/pessoas`.
  Expected: o JSON com `"total":6`, e o "José Ávila" aparece na ordem entre os "J".
- [ ] **Step 3: Run** `docker compose restart backend` e de novo o `curl`.
  Expected: `"total":6`, sem duplicar.
- [ ] **Step 4: Run** `docker compose --profile testes run --rm unidade-mysql`.
  Expected: `ok    contrato: mysql (N casos)` e 0 falha(s).
- [ ] **Step 5: Run** `docker compose --profile testes run --rm unidade`,
  `docker compose --profile testes run --rm testes` e
  `docker compose --profile testes run --rm frontend-testes`. Expected: todos com 0 falha(s).
- [ ] **Step 6: Run** `./scripts/smoke-test.sh` no Git Bash. Expected: todos `[OK]`. O site em
  `http://localhost:8080` mostra os 6 do seed.
- [ ] **Step 7: Commit** `git commit -m "Docker: MySQL 8.4, seed na subida e contrato contra o MySQL"`

### Task 9: Documentação e execução local

**Files:**
- Modify: `README.md` (seções 1, 2, 3, 6 e 7, mais as "Melhorias" no topo)
- Modify: `iniciar.ps1`

- [ ] **Step 1:** No `iniciar.ps1`, rode `php backend/bin/seed.php` depois do `init-db.php`. Se o
  `init-db` sair com erro, mostre a mensagem e pare.
- [ ] **Step 2:** No README:
  - stack com MySQL 8.4;
  - variáveis `DB_*`, `SEED`, `APP_ENV` e `RELOGIO_FIXO`;
  - o aviso "dados antigos: apague `backend/var/` ou rode `docker compose down -v`";
  - os comandos novos de teste (`rodarIsolado.php` e `unidade-mysql`);
  - a seção 6 explicando os dois bancos;
  - a linha nova em "Melhorias".
- [ ] **Step 3: Run** `.\iniciar.ps1` com `backend/var/` apagado e abra `http://localhost:8080`.
  Expected: o painel mostra 6 pessoas.
- [ ] **Step 4: Run** `php backend/tests/unidade.php` e `php backend/tests/rodarIsolado.php`.
  Expected: 0 falha(s) nos dois.
- [ ] **Step 5: Commit** `git commit -m "Docs: dois bancos, seed e testes isolados"`
