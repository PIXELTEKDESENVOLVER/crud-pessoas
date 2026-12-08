# Etapa 2b — Pacientes — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Paciente ganha data de nascimento, telefone e convênio, validados nos dois lados; a lista ganha busca por nome (sem acento) ou CPF; a tabela mostra idade; o seed cria 40 pacientes.

**Architecture:** O validador do backend recebe o `Relogio` (a regra "não pode ser futura" depende de hoje). A entidade, os dois esquemas, o repositório PDO e o dublê ganham as colunas novas, provadas pelo contrato nos três bancos. A busca fica no repositório (`todos(string $busca = '')`), em SQL portátil com `LIKE ... ESCAPE '!'`. No front, um módulo puro `formatos.js` (telefone, idade, convênio) e o `validador.js` com as mesmas mensagens do backend.

**Tech Stack:** PHP 8.3 sem framework, PDO (SQLite e MySQL 8.4), JS ES modules; suítes próprias (`backend/tests/unidade.php`, `rodarIsolado.php`, `unidadeMysql.php`, `frontend/tests/rodar.js`) e `scripts/smoke-test.sh`.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (5.1, 5.2 "Paciente", 5.4 "Pacientes", 5.6 e a linha 2b da seção 6).

## Global Constraints

- `data_nascimento`: obrigatória, `YYYY-MM-DD`, não pode ser futura nem ter mais de 130 anos (hoje = relógio da clínica, `America/Sao_Paulo`).
- `telefone`: obrigatório; guardado só com dígitos; 10 ou 11 dígitos com DDD; exibido com máscara.
- `convenio`: opcional, até 60 caracteres; vazio é exibido como "Particular".
- Busca: `GET /pacientes?busca=` procura no nome (sem diferenciar maiúsculas nem acentos, via `nome_busca`) **ou** nos dígitos do CPF.
- Seed: 40 pacientes, só no banco vazio.
- Fica para a etapa 4 (precisa de consultas): `409 paciente_com_consultas` e o botão "Histórico".
- Sem framework, sem dependências; SQL igual nos dois bancos; mensagens de validação idênticas no PHP e no JS.

## Mensagens (exatas, PHP e JS)

| Campo | Situação | Mensagem |
|---|---|---|
| data_nascimento | vazia | `A data de nascimento é obrigatória.` |
| | fora do formato ou data inexistente (`2023-02-29`, `1990-13-01`, `10/05/1990`) | `Informe a data de nascimento no formato AAAA-MM-DD.` |
| | depois de hoje | `A data de nascimento não pode ser no futuro.` |
| | antes de hoje menos 130 anos | `A data de nascimento não pode ser de mais de 130 anos atrás.` |
| telefone | vazio | `O telefone é obrigatório.` |
| | dígitos ≠ 10 ou 11, ou DDD começando com 0 | `Informe o telefone com DDD (10 ou 11 dígitos).` |
| convenio | mais de 60 caracteres | `O convênio deve ter no máximo 60 caracteres.` |

## JSON de um paciente

`{id, nome, cpf, rg, nome_genitora, data_nascimento, telefone, convenio, criado_em}` — `telefone` só dígitos, `convenio` `""` quando particular.

## Review Focus

1. Busca com `%`, `_`, `'` ou `!` → tratados como texto, sem erro de SQL e sem casar tudo. Teste no contrato (Task 3).
2. Datas inexistentes ou em outro formato (`2023-02-29`, `1990-13-01`, `10/05/1990`, `1990-5-1`) → 422 de formato, nunca aceitas "ajeitadas" pelo PHP. Teste em Task 1.
3. Limites: nascer hoje é válido (idade 0); amanhã não; exatamente 130 anos atrás é válido; um dia antes disso não. Teste em Task 1 (relógio fixo) e no JS em Task 5.
4. Telefone digitado com máscara ou espaços (`(11) 98765-4321`) é normalizado; `+55 11 98765-4321` (13 dígitos) é recusado. Teste em Task 1 e Task 5.
5. Banco de uma versão anterior (tabela `pacientes` sem as colunas novas) → o `init-db` para com instrução clara, em vez de 500 no primeiro pedido. Teste em Task 2.

---

### Task 1: Validação dos campos novos no backend

**Files:**
- Modify: `backend/src/Domain/PacienteValidator.php`, `backend/src/Bootstrap.php`
- Modify: `backend/tests/grupos/validacao.php`, `backend/tests/apoioHttp.php` (corpo padrão de POST/PUT), `backend/tests/casos/*.php` onde montam corpo à mão, `scripts/smoke-test.sh` (payloads)
- Modify: todo `new PacienteValidator(` nos testes

**Interfaces:**
- Produces: `PacienteValidator::__construct(Relogio $relogio)`. `validar()` devolve em `dados()` também `data_nascimento` (`Y-m-d`), `telefone` (só dígitos) e `convenio` (espaços normalizados, `''` se vazio).
- Consumes: `App\Tempo\Relogio`, `RelogioFixo` (etapa 1a).

- [ ] **Step 1: Write the failing tests** em `grupos/validacao.php`, com `new PacienteValidator(relogioDeTeste())` (hoje = 2026-12-07) e `dadosValidos()` ganhando `data_nascimento => '1990-05-10'`, `telefone => '(11) 98765-4321'`, `convenio => ''`:
  - normaliza: `telefone` vira `'11987654321'`; `'  Unimed   Rio '` vira `'Unimed Rio'`; convênio ausente vira `''`.
  - cada linha da tabela de mensagens acima, com a mensagem exata: `''`; `'2023-02-29'`; `'1990-13-01'`; `'10/05/1990'`; `'1990-5-1'`; `'2026-12-08'`; `'1896-12-06'`; telefone `''`, `'1198765432'` (10 → válido), `'119876543'` (9), `'+55 11 98765-4321'` (13), `'(01) 98765-4321'`; convênio com 61 caracteres.
  - válidos nos limites: `'2026-12-07'` (hoje) e `'1896-12-07'` (130 anos exatos).
- [ ] **Step 2: Run** `php backend/tests/unidade.php` · Expected: `FALHA validação` (e erro de construtor onde o validador é criado sem relógio).
- [ ] **Step 3: Implement.** Data: `DateTimeImmutable::createFromFormat('!Y-m-d', $v, $fuso)` e exigir que `format('Y-m-d') === $v` (recusa datas "ajeitadas"); comparar com `relogio->agora()->setTime(0,0)` e com o mesmo dia menos 130 anos (`modify('-130 years')`). Telefone: `preg_replace('/\D+/', '', ...)`, 10 ou 11 dígitos e primeiro dígito ≠ 0. Convênio: `mb_strlen <= 60`. `Bootstrap` passa `Config::relogio()`. Corpos de teste HTTP e do smoke test ganham os três campos.
- [ ] **Step 4: Run** `php backend/tests/unidade.php` e `php backend/tests/rodarIsolado.php` · Expected: `0 falha(s)` nos dois (a persistência ainda ignora os campos novos).
- [ ] **Step 5: Commit** — `"Paciente: validação de nascimento, telefone e convênio"`.

### Task 2: Persistência dos campos novos

**Files:**
- Modify: `backend/src/Domain/Paciente.php`, `backend/src/Http/PacientePresenter.php`, `backend/src/Service/PacienteService.php` (`montar`), `backend/src/Repository/PdoPacienteRepository.php`, `backend/src/Database/Esquema.php`, `backend/src/Database/Semeador.php` (os 6 atuais ganham os campos), `backend/database/schema.sqlite.sql`, `backend/database/schema.mysql.sql`
- Create: `backend/tests/apoioPaciente.php` (carregado por `unidade.php` e `unidadeMysql.php`)
- Modify: `backend/tests/contrato.php`, `backend/tests/repositorioEmMemoria.php`, `backend/tests/grupos/esquema.php`, demais `new Paciente(` nos testes

**Interfaces:**
- Produces:
  - `Paciente::__construct(?int $id, string $nome, Cpf $cpf, string $rg, string $nomeGenitora, string $dataNascimento, string $telefone, string $convenio, ?string $criadoEm = null)` com getters `dataNascimento(): string`, `telefone(): string`, `convenio(): string`.
  - Colunas: SQLite `data_nascimento TEXT NOT NULL`, `telefone VARCHAR(11) NOT NULL`, `convenio VARCHAR(60) NOT NULL DEFAULT ''`; MySQL `data_nascimento DATE NOT NULL`, mesmas outras. O repositório devolve sempre `'Y-m-d'`.
  - Presenter com as chaves do "JSON de um paciente" acima.
  - Teste: `function paciente(?int $id, string $nome, string $cpf, array $troca = []): Paciente` — padrões `rg 'SP-1'`, `nome_genitora 'Mãe Teste'`, `data_nascimento '1990-05-10'`, `telefone '11987654321'`, `convenio ''`.
  - `Esquema::verificar` consulta `nome_busca, data_nascimento, telefone, convenio` e falha com `RuntimeException('Banco de uma versão anterior (faltam colunas em pacientes): apague backend/var/ (local) ou rode docker compose down -v.')`.
- [ ] **Step 1: Write the failing tests.** Contrato: criar com `data_nascimento '2001-02-28'`, `telefone '2134567890'`, `convenio 'Amil'` e `buscar` devolve os três iguais; `atualizar` troca os três e persiste; convênio `''` volta `''`. Esquema: um banco SQLite criado com a tabela `pacientes` **sem** `data_nascimento` faz `Esquema::aplicar` lançar a mensagem acima. Os demais testes passam a usar `paciente(...)`.
- [ ] **Step 2: Run** `php backend/tests/unidade.php` · Expected: falha no contrato e no esquema.
- [ ] **Step 3: Implement** os arquivos da lista.
- [ ] **Step 4: Run** `php backend/tests/unidade.php`, `php backend/tests/rodarIsolado.php` e `docker compose --profile testes run --rm --build unidade-mysql` · Expected: `0 falha(s)` nos três. Acrescente na suíte HTTP (`casos/crud.php`) que o `GET /pacientes/{id}` depois do POST traz `data_nascimento`, `telefone` só com dígitos e `convenio`.
- [ ] **Step 5: Commit** — `"Paciente: nascimento, telefone e convênio no banco e na API"`.

### Task 3: Busca por nome ou CPF

**Files:**
- Modify: `backend/src/Http/Request.php`, `backend/src/Repository/PacienteRepository.php`, `PdoPacienteRepository.php`, `backend/src/Service/PacienteService.php`, `backend/src/Controller/PacienteController.php`, `backend/src/Routes.php`
- Modify: `backend/tests/repositorioEmMemoria.php`, `backend/tests/contrato.php`, `backend/tests/grupos/rotas.php` (ou o grupo que testa `Request`), `backend/tests/casos/crud.php`

**Interfaces:**
- Produces:
  - `Request::query(string $nome): ?string` (lido da query string do `REQUEST_URI`; o caminho continua sem ela).
  - `PacienteRepository::todos(string $busca = ''): array` — `trim` vazio devolve todos; senão casa `nome_busca LIKE %NomeBusca::de($busca)%` **ou** (se a busca tiver dígitos) `cpf LIKE %<só os dígitos>%`. Mesma ordem de sempre (`nome_busca, id`). `%`, `_` e `!` escapados com `ESCAPE '!'`.
  - `PacienteService::listar(string $busca = '')`; `PacienteController::index(Request $request)`.
- [ ] **Step 1: Write the failing tests.** Contrato (nos três bancos), com os 5 pacientes do contrato: `todos('jose')` acha "José…"; `todos('ÁLVARO')` acha "Álvaro Reis"; `todos('4447')` acha o CPF `11144477735`; `todos('111.444')` também; `todos('  ')` devolve os 5; `todos('%')`, `todos('_')`, `todos("'")` e `todos('!')` devolvem `[]` sem exceção; `todos('zz')` devolve `[]`. `Request`: `query('busca')` de `/pacientes?busca=jos%C3%A9` é `'josé'` e `path()` é `/pacientes`; ausente é `null`. HTTP: `GET /pacientes?busca=<nome único criado no teste>` devolve só ele e `meta.total` 1.
- [ ] **Step 2: Run** `php backend/tests/unidade.php` · Expected: falha no contrato e no `Request`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** unidade, `rodarIsolado.php` e `unidade-mysql` · Expected: `0 falha(s)`.
- [ ] **Step 5: Commit** — `"Pacientes: busca por nome sem acento ou por CPF"`.

### Task 4: Seed com 40 pacientes

**Files:**
- Modify: `backend/src/Database/Semeador.php`, `backend/tests/grupos/semeador.php`, `backend/bin/seed.php` (só a mensagem, se precisar)

**Interfaces:**
- Consumes: `Paciente` (Task 2), `PacienteRepository::todos()`.
- Os 40: os 6 atuais primeiro; todos com CPF válido e único; nomes brasileiros com acento; idades de 0 a 95 anos (ao menos 3 menores de 12 e 3 com mais de 65), datas fixas no código; telefones fixos (10 e 11 dígitos, DDDs variados); cerca de um terço com convênio `''` e o resto entre `Unimed`, `Bradesco Saúde`, `SulAmérica`, `Amil` e `Hapvida`.
- [ ] **Step 1: Write the failing test** em `grupos/semeador.php`: `semear()` num banco vazio devolve `40`; todos os CPFs são válidos (`Cpf::valido()`) e distintos; todos passam no `PacienteValidator` com `relogioDeTeste()`; rodar de novo devolve `0`.
- [ ] **Step 2: Run** `php backend/tests/unidade.php` · Expected: `FALHA semeador` (devolve 6).
- [ ] **Step 3: Implement** a lista.
- [ ] **Step 4: Run** unidade → `0 falha(s)`.
- [ ] **Step 5: Commit** — `"Seed: 40 pacientes com nascimento, telefone e convênio"`.

### Task 5: Front — formatos e validação

**Files:**
- Create: `frontend/public/js/formatos.js`, `frontend/tests/grupos/formatos.js`
- Modify: `frontend/public/js/validador.js`, `frontend/tests/grupos/validacao.js`, `frontend/tests/rodar.js`

**Interfaces:**
- Produces (`formatos.js`):
  - `formatarTelefone(valor: string): string` — máscara progressiva: `'11987654321'` → `'(11) 98765-4321'`; `'1134567890'` → `'(11) 3456-7890'`; `'119'` → `'(11) 9'`; ignora o que não é dígito; corta em 11 dígitos.
  - `calcularIdade(dataNascimento: 'YYYY-MM-DD', hoje: Date): number` — anos completos; aniversário hoje conta; nascido em 29/02 completa ano em 01/03 nos anos não bissextos.
  - `exibirConvenio(convenio: string): string` — vazio ou só espaços → `'Particular'`.
- `validarPaciente(dados, hoje = new Date())` com as mensagens da tabela acima; datas comparadas como texto `YYYY-MM-DD` montado com o dia local de `hoje`.
- [ ] **Step 1: Write the failing tests.** `formatos`: os exemplos acima; `calcularIdade('1990-05-10', new Date(2026, 11, 7))` → 36; véspera e dia do aniversário; `'2000-02-29'` em 2025-02-28 → 24 e em 2025-03-01 → 25; nascido hoje → 0. `validação`: os mesmos casos de mensagem da Task 1 com `hoje = new Date(2026, 11, 7)`.
- [ ] **Step 2: Run** `docker compose --profile testes run --rm frontend-testes` · Expected: falha ao importar `formatos.js` / `FALHA validação`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** o mesmo comando · Expected: `0 falha(s)`.
- [ ] **Step 5: Commit** — `"Front: formatos de telefone, idade e convênio; validação dos campos novos"`.

### Task 6: Front — tela de pacientes com busca, idade e campos novos

**Files:**
- Modify: `frontend/public/pacientes.html`, `frontend/public/js/api.js`, `frontend/public/js/ui/formulario.js`, `frontend/public/js/ui/tabela.js`, `frontend/public/js/paginas/pacientes.js`, `frontend/public/css/style.css`
- Modify: `frontend/tests/grupos/api.js`, `frontend/tests/grupos/formulario.js` (se a máscara de telefone reaproveitar a lógica de cursor), `README.md`

**Interfaces:**
- Consumes: `formatarTelefone`, `calcularIdade`, `exibirConvenio`, `validarPaciente` (Task 5); `GET /pacientes?busca=` (Task 3).
- `pacientesApi.listar(busca = '')` → `GET /pacientes` ou `GET /pacientes?busca=<encodeURIComponent>`.
- Formulário: `data_nascimento` (`type="date"`, `max` = hoje, posto pelo JS), `telefone` (`inputmode="tel"`, máscara ao digitar, `maxlength 15`), `convenio` (`maxlength 60`, `placeholder "Particular"`); cada um com `label`, `aria-describedby` e `<p class="erro-campo" data-erro-de="...">` como os atuais. A edição preenche os três.
- Tabela: colunas **Nome, CPF, Idade, Telefone, Convênio, Cadastrado em, Ações** (RG e nome da genitora saem da tabela e continuam no formulário). Idade como `"36 anos"` (`"1 ano"`, `"0 anos"`).
- Busca: `<input type="search" id="busca" aria-label="Buscar por nome ou CPF" placeholder="Buscar por nome ou CPF">` acima da tabela; dispara 300 ms depois da última tecla; sem resultado mostra `Nenhum paciente encontrado para "<termo>".` (texto via `textContent`); o contador diz `N pacientes encontrados.` durante a busca.
- [ ] **Step 1: Write the failing test** em `grupos/api.js`: `listar('josé')` chama a URL `.../pacientes?busca=jos%C3%A9`; `listar('')` e `listar()` chamam `.../pacientes`.
- [ ] **Step 2: Run** `docker compose --profile testes run --rm frontend-testes` · Expected: `FALHA api`.
- [ ] **Step 3: Implement** a tela e o README (campos e regras, `?busca=` na tabela de rotas e nos exemplos com curl, contagens de testes, seed de 40, nota de que um banco anterior precisa de `docker compose down -v`).
- [ ] **Step 4: Verify.**
  - `docker compose --profile testes run --rm frontend-testes` → `0 falha(s)`.
  - `docker compose down -v` e `docker compose up --build -d`; `curl -s http://127.0.0.1:8081/pacientes` → `"total":40`.
  - Todas as suítes no compose (`unidade`, `unidade-mysql`, `testes`) e o smoke test → `0 falha(s)` / `todas as verificações passaram`.
  - Navegador em `http://127.0.0.1:8080/pacientes.html`: cadastrar com os campos novos (telefone mascarado ao digitar); erro de data futura aparece no campo; buscar "jose" acha "José Ávila"; buscar parte de um CPF acha o paciente; a coluna Idade e "Particular" aparecem; editar preenche os três campos; em 375 px a tabela rola na horizontal.
- [ ] **Step 5: Commit** — `"Front: pacientes com busca, idade, telefone e convênio; README"`.
