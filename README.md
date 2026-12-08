# Cadastro de Pacientes — CRUD didático (frontend + backend separados)

> **Melhorias feitas neste trabalho** (sobre o projeto original do livro):
>
> - **Painel com cards** no topo: total de pacientes, cadastros de hoje e último cadastro.
> - **Tema escuro moderno** (`frontend/public/css/style.css`), com todas as cores em variáveis CSS.
> - **Data de cadastro** exposta pela API (`criado_em`, ISO 8601 em UTC) e mostrada na tabela.
>   A data passa por todas as camadas (`Paciente` → `PdoPacienteRepository` → `PacientePresenter`) e não
>   muda na edição.
> - **Testes novos**: 2 casos de contrato do repositório (rodados no SQLite e no dublê em memória) e
>   8 casos do cálculo do painel (`frontend/tests/grupos/resumo.js`).
> - **Menu lateral e uma página por tela** (Etapa 1b): Painel, Agenda, Pacientes e Médicos;
>   no celular o menu vira barra no topo. A Agenda ainda está "em construção".
> - **Rodar sem Docker** no Windows: `.\iniciar.ps1` (usa o servidor embutido do PHP).
> - **Dois bancos, o mesmo código** (Etapa 1a): MySQL 8.4 no Docker e SQLite local e nos testes,
>   escolhidos por `DB_DRIVER`. O SQL ficou portátil: as datas são geradas no PHP por um relógio
>   injetável, e a ordenação usa `nome_busca` (sem acento), igual nos dois bancos. O mesmo
>   contrato do repositório passa no SQLite, no dublê em memória e no MySQL.
> - **Dados de demonstração** (`bin/seed.php`): o sistema já abre com pacientes fictícios, sem
>   duplicar quando reinicia: 40 pacientes com nascimento, telefone e convênio, e 8 médicos.
> - **Ficha do paciente** (Etapa 2b): data de nascimento, telefone (com DDD) e convênio
>   (vazio = Particular). A tabela mostra Idade, Telefone e Convênio; o RG e o nome da mãe
>   continuam no formulário.
> - **Busca** (Etapa 2b): `GET /pacientes?busca=` acha por nome **sem acento** ("jose" acha
>   "José") ou por parte do CPF; na tela, a caixa de busca filtra 300 ms depois da última tecla.
> - **Médicos** (Etapa 3): cadastro com CRM (número + UF, único por estado) e especialidade de
>   uma lista fixa; ativar e desativar (inativo não recebe consulta nova, mas fica no histórico).
>   Excluir médico com consultas ou desativar médico com consultas futuras devolve `409`. As
>   consultas chegam na Etapa 4: até lá o serviço conta consultas por uma interface
>   (`ConsultasDoMedico`) que responde 0, e as regras já estão testadas com um dublê.
> - **Suíte HTTP isolada** (`tests/rodarIsolado.php`): sobe uma API própria com banco temporário,
>   em vez de sujar o banco de demonstração.
>
> A validação de CPF (dígitos verificadores, sequências repetidas e CPF único) já existia nos dois
> lados e foi mantida.

Projeto de estudo que implementa um CRUD completo (**C**reate, **R**ead, **U**pdate, **D**elete) de pacientes
(`nome`, `cpf`, `rg`, `nome da genitora`, `data de nascimento`, `telefone`, `convênio`).

O objetivo é **pedagógico**: mostrar, com o mínimo de ferramentas possível, como um frontend e um backend
separados se comunicam por HTTP/JSON, e como organizar o código em camadas.

**Sem frameworks.** Nada de Laravel, Symfony, React, Vue, jQuery, Bootstrap, Composer ou npm.
Apenas Apache, PHP, JavaScript, HTML, CSS e Docker. (O `frontend/package.json` existe só para
declarar `type: module` e o script `npm test`; não há dependências para instalar.)

---

## 1. Stack e portas

| Camada        | Tecnologia                                 | Endereço                 |
| ------------- | ------------------------------------------ | ------------------------ |
| Frontend      | Apache `httpd:2.4-alpine` + HTML/CSS/JS    | http://localhost:8080    |
| Backend (API) | Apache + PHP 8.3 (imagem `php:8.3-apache`) | http://localhost:8081    |
| Banco         | MySQL 8.4 (Docker) ou SQLite (local), PDO  | interno (sem porta)      |

```
┌──────────────────────────┐        HTTP + JSON        ┌──────────────────────────┐
│  Navegador               │  fetch() + CORS           │  API PHP                 │
│  http://localhost:8080   │ ───────────────────────►  │  http://localhost:8081   │
│  HTML + CSS + JS (ESM)   │ ◄───────────────────────  │  Router → Controller →   │
└──────────────────────────┘        JSON / erros       │  Service → Repository    │
                                                       │  → PDO → MySQL / SQLite  │
                                                       └──────────────────────────┘
```

Os dois containers são independentes: o frontend **não** executa PHP e a API **não** devolve HTML.
O único contrato entre eles é a API JSON documentada abaixo.

---

## 2. Como executar

Pré-requisitos: Docker e Docker Compose.

```bash
# na raiz do projeto
docker compose up --build
```

Aguarde o backend ficar `healthy` e acesse <http://localhost:8080>. Na primeira subida, o MySQL
cria o banco, a API cria as tabelas e grava os dados de demonstração.

**Sem Docker (Windows, com PHP 8.3):** `.\iniciar.ps1` sobe a API e o site com o servidor
embutido do PHP e um SQLite em `backend/var/clinica.sqlite`.

> **Dados antigos.** O SQLite local agora é `backend/var/clinica.sqlite`; o antigo
> `pessoas.sqlite` é simplesmente ignorado (pode apagar `backend/var/`). Se `DB_PATH` apontar
> para um banco sem a coluna `nome_busca`, o `init-db` para com uma mensagem clara. No Docker,
> depois de mudar o esquema, rode `docker compose down -v`: os dados são de demonstração.
> Desde a Etapa 2a a tabela se chama `pacientes`; a tabela `pessoas` de um banco anterior fica
> esquecida (a API não a lê), e o seed preenche a nova.
> A Etapa 2b acrescentou colunas (`data_nascimento`, `telefone`, `convenio`): um banco de antes
> faz o `init-db` parar com instrução. Rode `docker compose down -v` (Docker) ou apague
> `backend/var/` (local).

Variáveis de ambiente da API:

| Variável | Padrão | Para quê |
| -------- | ------ | -------- |
| `DB_DRIVER` | `sqlite` | `sqlite` ou `mysql` |
| `DB_PATH` | `backend/var/clinica.sqlite` | arquivo do SQLite |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | porta `3306` | conexão com o MySQL |
| `SEED` | ligado | `0` desliga os dados de demonstração |
| `APP_ENV`, `RELOGIO_FIXO` | vazios | só com `APP_ENV=teste` o `RELOGIO_FIXO` prende a hora da API (usado pela suíte HTTP) |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:8080,http://127.0.0.1:8080` | origens do navegador aceitas |

Para parar:

```bash
docker compose down          # mantém o banco (volume)
docker compose down -v       # apaga também o banco
```

Para ver logs:

```bash
docker compose logs -f backend
docker compose logs -f frontend
```

---

## 3. Estrutura do projeto

```
.
├── docker-compose.yml          # serviços da aplicação + perfis de teste
├── backend/
│   ├── Dockerfile              # php:8.3-apache + mod_rewrite + pdo_mysql
│   ├── bin/init-db.php         # cria as tabelas (espera o MySQL subir)
│   ├── bin/seed.php            # dados de demonstração, só com o banco vazio
│   ├── database/schema.sqlite.sql  # DDL do SQLite
│   ├── database/schema.mysql.sql   # DDL do MySQL (mesmas colunas e restrições)
│   ├── docker/
│   │   ├── apache-vhost.conf   # DocumentRoot -> public/
│   │   ├── php.ini
│   │   └── entrypoint.sh       # inicializa o banco e sobe o Apache
│   ├── public/
│   │   ├── index.php           # front controller (único arquivo acessível)
│   │   └── .htaccess           # encaminha tudo para index.php
│   ├── tests/                  # suítes sem PHPUnit, assertivas próprias
│   │   ├── unidade.php         # runner: 270 casos, sem rede e sem banco em arquivo
│   │   ├── unidadeMysql.php    # os contratos de paciente e de médico contra o MySQL (Docker)
│   │   ├── rodarIsolado.php    # sobe uma API com banco temporário e roda a suíte HTTP
│   │   ├── rodar.php           # suíte HTTP: 75 casos
│   │   ├── contrato.php        # 22 promessas de PacienteRepository, rodadas 3×
│   │   ├── repositorioEmMemoria.php # dublê que prova o contrato sem SQL
│   │   ├── assertivas.php      # micro-runner (afirmar, afirmarIgual, capturar)
│   │   ├── http.php            # cliente HTTP mínimo (sem curl)
│   │   ├── apoioHttp.php       # pedido à API, CPF novo, paciente descartável
│   │   ├── grupos/             # relógio, nome de busca, configuração, esquema, semeador, cpf, validação, ...
│   │   └── casos/              # HTTP: crud e protocolo (CORS, 405, JSON)
│   └── src/
│       ├── autoload.php        # autoload PSR-4 sem Composer
│       ├── Bootstrap.php       # composition root (monta as dependências)
│       ├── Routes.php          # tabela de rotas da API
│       ├── Config/             # variáveis de ambiente
│       ├── Database/           # fábrica de conexão PDO
│       ├── Domain/             # Paciente, Cpf, ValidationResult, validador + interface
│       ├── Repository/         # interface + implementação PDO
│       ├── Service/            # regras de negócio (CPF único etc.)
│       ├── Controller/         # tradução HTTP <-> serviço
│       ├── Http/               # Request, Response, Router, Cors, ErrorHandler, Presenter
│       └── Exception/          # erros com semântica HTTP (sem JSON)
├── frontend/
│   ├── Dockerfile              # httpd:2.4-alpine
│   ├── package.json            # só metadados + script de teste (sem dependências)
│   ├── tests/                  # suíte do navegador, sem npm install
│   │   ├── rodar.js            # runner: 146 casos (cpf, validação, api, formulário, resumo, navegação, menu, formatos, última resposta, validação de médico)
│   │   ├── assertivas.js       # micro-runner (afirmar, afirmarIgual, capturar)
│   │   ├── apoio/domFalso.js   # documento falso mínimo para testar o menu sem navegador
│   │   └── grupos/             # um arquivo por grupo
│   └── public/
│       ├── index.html          # Painel (cards de resumo)
│       ├── pacientes.html      # cadastro de pacientes
│       ├── agenda.html         # em construção
│       ├── medicos.html        # em construção
│       ├── css/style.css
│       └── js/
│           ├── config.js       # endereço da API
│           ├── navegacao.js    # lista de páginas e qual está aberta (puro)
│           ├── api.js          # cliente HTTP (fetch injetável)
│           ├── cpf.js          # máscara e validação de CPF
│           ├── validador.js    # validação dos campos no navegador
│           ├── ui.js           # fachada da apresentação
│           ├── ui/
│           │   ├── formulario.js  # campos, erros e eventos
│           │   ├── tabela.js      # listagem, carregamento e ações
│           │   ├── mensagens.js   # feedback ao usuário
│           │   ├── painel.js      # cards de resumo
│           │   └── menu.js        # menu lateral (createElement, sem innerHTML)
│           └── paginas/        # um script por página: comum, painel, pacientes, agenda, medicos
└── scripts/smoke-test.sh       # teste de fumaça do CRUD com curl
```

**Por que essa divisão?** Cada arquivo tem uma responsabilidade (SRP):

- `Domain/Paciente` não conhece HTTP nem SQL; `PacienteValidator` devolve um `ValidationResult` (dados + erros);
- `Controller` só converte HTTP em chamadas de serviço;
- `Service` aplica regras (validação, CPF único) e depende de `PacienteRepository` e `PacienteValidatorInterface`;
- `Repository` é uma interface; `PdoPacienteRepository` é a implementação PDO (SQLite e MySQL).
  Trocar banco = criar outra implementação e mudar uma linha do `Bootstrap`.
- `Http/ErrorHandler` é o único lugar que transforma exceções em JSON de erro;
- `Http/PacientePresenter` é o único lugar que define o formato de saída de um paciente.

---

## 4. API

Base: `http://localhost:8081`

O mesmo contrato que o livro documenta no capítulo 3 e implementa no capítulo 10. Lá os caminhos
ganham o prefixo `/api` porque o mesmo processo também serve o site em HTML; aqui a API é o sistema
inteiro, então as rotas ficam na raiz.

| Método   | Rota            | Descrição            | Sucesso |
| -------- | --------------- | -------------------- | ------- |
| `GET`    | `/health`       | Verificação de saúde | `200`   |
| `GET`    | `/pacientes`      | Lista pacientes (`?busca=` filtra por nome ou CPF) | `200`   |
| `GET`    | `/pacientes/{id}` | Busca um paciente     | `200`   |
| `POST`   | `/pacientes`      | Cadastra paciente      | `201`   |
| `PUT`    | `/pacientes/{id}` | Atualiza paciente      | `200`   |
| `DELETE` | `/pacientes/{id}` | Remove paciente        | `204`   |
| `GET`    | `/medicos`        | Lista médicos (`?ativos=1` traz só os ativos) | `200` |
| `GET`    | `/medicos/{id}`   | Busca um médico        | `200`   |
| `POST`   | `/medicos`        | Cadastra médico        | `201`   |
| `PUT`    | `/medicos/{id}`   | Atualiza médico (inclui `ativo`) | `200` |
| `DELETE` | `/medicos/{id}`   | Remove médico          | `204`   |
| `GET`    | `/especialidades` | Lista fixa de especialidades | `200` |

### Corpo de entrada (POST/PUT)

```json
{
  "nome": "Maria da Silva",
  "cpf": "529.982.247-25",
  "rg": "12.345.678-9",
  "nome_genitora": "Ana da Silva",
  "data_nascimento": "1990-05-14",
  "telefone": "(11) 98765-4321",
  "convenio": "Unimed"
}
```

O CPF pode ser enviado com ou sem máscara: a API guarda apenas os 11 dígitos. O telefone também:
a API guarda só os dígitos. `convenio` pode ir vazio (paciente particular).

### Resposta de sucesso

```json
{
  "data": {
    "id": 1,
    "nome": "Maria da Silva",
    "cpf": "52998224725",
    "rg": "12.345.678-9",
    "nome_genitora": "Ana da Silva",
    "data_nascimento": "1990-05-14",
    "telefone": "11987654321",
    "convenio": "Unimed",
    "criado_em": "2026-12-07T13:00:00Z"
  }
}
```

A listagem inclui `meta.total`. Com `?busca=`, ela traz só quem tem o termo no nome (sem
diferenciar acento nem maiúscula) ou, se o termo tiver dígitos, no CPF; `%` e `_` são
procurados literalmente. O `POST` devolve também o cabeçalho `Location: /pacientes/{id}`.

### Resposta de erro

```json
{
  "error": {
    "code": "validation_error",
    "message": "Existem campos inválidos na requisição.",
    "fields": {
      "cpf": "O CPF informado é inválido."
    }
  }
}
```

Os códigos são `validation_error`, `not_found`, `route_not_found`, `method_not_allowed`,
`invalid_json`, `unsupported_media_type`, `cpf_conflict` e `internal_error` — os mesmos do livro.
A Etapa 3 acrescentou `crm_conflict`, `medico_com_consultas` e `medico_com_consultas_pendentes`
(este com `details.pendentes`, a quantidade de consultas que impede a desativação).

| Status | Quando acontece                                       |
| ------ | ----------------------------------------------------- |
| `400`  | JSON malformado                                       |
| `404`  | Rota ou paciente inexistente                            |
| `405`  | Método não permitido na rota (responde `Allow`)       |
| `409`  | CPF ou CRM recusado pelo `UNIQUE` (corrida); excluir ou desativar médico com consultas |
| `415`  | Corpo enviado sem `Content-Type: application/json`    |
| `422`  | Validação de campos (inclusive CPF duplicado)         |
| `500`  | Erro inesperado (detalhes apenas no log do container) |

### Exemplos com curl

```bash
curl http://localhost:8081/pacientes

curl 'http://localhost:8081/pacientes?busca=jose'

curl -X POST http://localhost:8081/pacientes \
  -H 'Content-Type: application/json' \
  -d '{"nome":"Maria da Silva","cpf":"529.982.247-25","rg":"12.345.678-9","nome_genitora":"Ana da Silva","data_nascimento":"1990-05-14","telefone":"11987654321","convenio":""}'

curl -X PUT http://localhost:8081/pacientes/1 \
  -H 'Content-Type: application/json' \
  -d '{"nome":"Maria Santos","cpf":"529.982.247-25","rg":"12.345.678-9","nome_genitora":"Ana da Silva","data_nascimento":"1990-05-14","telefone":"11987654321","convenio":"Unimed"}'

curl -X DELETE http://localhost:8081/pacientes/1
```

---

## 5. Regras de validação

| Campo           | Regra                                                                |
| --------------- | -------------------------------------------------------------------- |
| `nome`          | Obrigatório, 3–120 caracteres, letras/espaços/apóstrofo/ponto/hífen  |
| `cpf`           | Obrigatório, 11 dígitos, dígitos verificadores válidos e **único**    |
| `rg`            | Obrigatório, 4–20 caracteres (letras, números, `.`, `/`, `-`, espaço) |
| `nome_genitora` | Mesmas regras do `nome`                                              |
| `data_nascimento` | Obrigatória, `AAAA-MM-DD`, data real, não no futuro e no máximo 130 anos atrás |
| `telefone`      | Obrigatório, com DDD: 10 ou 11 dígitos (a máscara é ignorada)         |
| `convenio`      | Opcional, até 60 caracteres; vazio aparece como "Particular"          |

Médico:

| Campo | Regra |
| --- | --- |
| `nome` | Mesmas regras do `nome` do paciente |
| `crm_numero` | Obrigatório, 4 a 7 dígitos (zero à esquerda é mantido) |
| `crm_uf` | Obrigatória, uma das 27 UFs (`sp` vira `SP`); o par número + UF é **único** |
| `especialidade` | Obrigatória, uma de: Clínica Geral, Cardiologia, Pediatria, Dermatologia, Ortopedia, Ginecologia, Neurologia, Psiquiatria |
| `ativo` | Opcional, `true` ou `false` (texto ou número são recusados); ausente = ativo ao criar, mantém ao editar |

A validação existe **nos dois lados**, de propósito:

- no navegador (`js/validador.js`) para dar retorno rápido ao usuário;
- na API (`Domain/PacienteValidator.php`), que é a **fonte da verdade**.

Nunca confie apenas na validação do frontend: qualquer pessoa pode chamar a API diretamente.

### CORS

Como o frontend (`:8080`) e a API (`:8081`) são origens diferentes, o navegador bloqueia as chamadas
`fetch` sem autorização. A classe `Http/Cors.php` responde com:

- `Access-Control-Allow-Origin` apenas para as origens listadas em `CORS_ALLOWED_ORIGINS`
  (padrão: `http://localhost:8080` e `http://127.0.0.1:8080`);
- `Vary: Origin` em todas as respostas, inclusive quando a origem é negada;
- resposta `204` para o *preflight* `OPTIONS`.

A classe `Http/Cors.php` não chama `header()`: devolve um mapa de cabeçalhos que o
`Bootstrap` anexa à `Response` (`withHeaders`). Assim a decisão fica testável,
separada do efeito de escrita na saída.

Para permitir outra origem, altere a variável no `docker-compose.yml` e recrie o backend:

```yaml
environment:
  CORS_ALLOWED_ORIGINS: "http://localhost:8080,http://localhost:3000"
```

O CORS é uma regra **do navegador**. `curl` e Postman ignoram esse bloqueio.

---

## 6. Banco de dados

**Dois bancos, o mesmo código.** No Docker, a API usa o **MySQL 8.4** (serviço `db`, volume
`db-data`). Na máquina e nos testes de unidade, usa **SQLite**. Quem escolhe é a variável
`DB_DRIVER`, lida em `Config::banco()`; `Database\Connection` monta o PDO do driver pedido, e
`Database\Esquema` aplica `database/schema.<driver>.sql`. O acesso é feito exclusivamente com
**PDO e prepared statements** (proteção contra SQL injection).

Para o mesmo SQL servir aos dois bancos:

- **Datas vêm do PHP, não do banco.** `strftime()` (SQLite) e `NOW()` (MySQL) são diferentes;
  por isso o repositório recebe um `Tempo\Relogio` e grava `criado_em`/`atualizado_em` em UTC,
  no formato ISO 8601. Nos testes, um `RelogioFixo` prende a hora.
- **Ordenação sem acento igual nos dois.** O SQLite só ignora maiúsculas em ASCII; o MySQL
  ignora também acentos. A coluna `nome_busca` guarda o nome já normalizado pelo PHP
  (`Domain\NomeBusca`), e o `ORDER BY` usa ela. No MySQL essa coluna usa `utf8mb4_bin`
  (compara bytes, como o SQLite), para que letras fora da tabela de acentos (Ł, ß, ø) e
  pontuação (`D'Ávila`, `D-Ávila`) também caiam na mesma ordem.
- **O mesmo contrato passa nos três:** `tests/contrato.php` roda contra o SQLite em memória, o
  dublê em memória e o MySQL (`unidade-mysql`).

Tabela (versão MySQL; a do SQLite tem as mesmas colunas):

```sql
CREATE TABLE IF NOT EXISTS pacientes (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nome           VARCHAR(120) NOT NULL,
    nome_busca     VARCHAR(120) NOT NULL,
    cpf            CHAR(11) NOT NULL,
    rg             VARCHAR(20) NOT NULL,
    nome_genitora  VARCHAR(120) NOT NULL,
    data_nascimento DATE NOT NULL,
    telefone       VARCHAR(11) NOT NULL,
    convenio       VARCHAR(60) NOT NULL DEFAULT '',
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_pacientes_cpf (cpf),
    KEY idx_pacientes_nome_busca (nome_busca)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS medicos (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nome           VARCHAR(120) NOT NULL,
    nome_busca     VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    crm_numero     VARCHAR(7) NOT NULL,
    crm_uf         CHAR(2) NOT NULL,
    especialidade  VARCHAR(40) NOT NULL,
    ativo          TINYINT(1) NOT NULL DEFAULT 1,
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_medicos_crm (crm_numero, crm_uf),
    KEY idx_medicos_nome_busca (nome_busca)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

Nenhuma regra de negócio mudou para trocar de banco: o `PacienteService` depende só da interface
`PacienteRepository` (DIP).

---

## 7. Testando

### 7.1 Suítes automatizadas (sem PHPUnit)

```bash
docker compose --profile testes run --rm unidade           # 270 casos, sem rede e sem banco em arquivo
docker compose --profile testes run --rm unidade-mysql     # 53 casos: os contratos de paciente e de médico contra o MySQL
docker compose --profile testes run --rm testes            # 75 casos HTTP, numa API própria com banco temporário
docker compose --profile testes run --rm frontend-testes   # 146 casos do navegador, sem instalar nada
```

Ou direto na máquina, se houver `php` e `node`:

```bash
php backend/tests/unidade.php                      # unidade + contrato
php backend/tests/rodarIsolado.php                 # HTTP: sobe a API num banco temporário e apaga no fim
cd frontend && node tests/rodar.js                 # ou: bun tests/rodar.js
```

A suíte HTTP nunca roda contra o banco de demonstração: `rodarIsolado.php` sobe o servidor
embutido do PHP com um SQLite temporário e o relógio fixo (`APP_ENV=teste`), roda
`tests/rodar.php` contra ele e apaga tudo no fim, passe ou falhe.

| Grupo | Casos | O que prova |
| ----- | ----: | ----------- |
| `cpf` | 11 | máscara, dígitos verificadores, sequências repetidas, entradas inválidas |
| `validação` | 36 | aceita e normaliza; uma mensagem por campo, com o texto exato |
| `resultado` | 5 | `ValidationResult` é imutável e preserva o primeiro erro do campo |
| `rotas` | 14 | `{id:int}` só casa com número, tipo desconhecido falha cedo, fábrica adia o controller |
| `serviço` | 19 | CPF único, 404 antes de validar, atualizar sem trocar o próprio CPF |
| `erros` | 15 | 422/405/404/400/409/500, `fields`, `Allow`, `UNIQUE` de CPF e 23000 que não é CPF |
| `contrato` | 35 × 3 | as **mesmas** promessas passam no `PdoPacienteRepository` (SQLite e MySQL) e no dublê em memória, incluindo data do relógio, ordenação sem acento, mensagem de CPF duplicado e busca por nome/CPF |
| `relógio` | 4 | relógio fixo, fuso da clínica e carimbo em UTC |
| `nome de busca` | 4 | minúsculas, sem acento, espaços simples |
| `configuração` | 7 | `DB_DRIVER`, `DB_*`, `RELOGIO_FIXO` só em `APP_ENV=teste`, chaves estrangeiras no SQLite |
| `esquema` | 5 | idempotente, CPF único, recusa banco antigo com instrução; banco da 2b ganha a tabela `medicos` |
| `semeador` | 13 | seed só em tabela vazia, sem duplicar; 40 pacientes e 8 médicos válidos, um por especialidade |
| `validação de médico` | 28 | CRM, UF, especialidade da lista e `ativo` booleano, com as frases exatas |
| `serviço de médico` | 17 | CRM único por UF, `ativo` mantido no PUT, 409 de exclusão e de desativação (dublê de consultas) |
| `erros de médico` | 4 | 409 com `details`, `UNIQUE` do CRM vira `crm_conflict` (SQLite e MySQL) |
| `contrato de médico` | 18 × 2 | o `PdoMedicoRepository` no SQLite e no MySQL: `ativo` booleano, ordem sem acento, `UNIQUE` (número, UF) |

A suíte HTTP (`rodar.php`) cobre 24 testes (os 6 últimos de médicos e especialidades): health, listagem, busca por nome sem acento, criação (201 + `Location`),
422 por campo, CPF repetido, busca, atualização, exclusão (204 e 404 depois), rota inexistente, a rota antiga `/pessoas` (404),
405 com `Allow`, JSON quebrado, `Content-Type` que não é JSON (415), `Content-Type` com caixa
diferente (`Application/JSON` é aceito), id não numérico (404 da rota, sem tocar no banco),
CORS (preflight, origem permitida e origem estranha) e `Content-Type`/`nosniff`. Cada teste cria
o próprio paciente com um CPF válido e inédito e apaga no fim, então a suíte pode rodar num banco com dados.

O contrato é o motivo de existir o dublê: as duas implementações passam pelos mesmos 35 casos,
o que transforma "respeita a interface" em algo verificado, e não apenas afirmado.

A suíte do frontend importa os módulos ES reais (`cpf.js`, `validador.js`, `api.js`,
`ui/formulario.js`) no Node, sem DOM e sem rede: `fetch` é injetado e a máscara recebe um objeto
com `value`/`selectionStart`. Cobre CPF, validação campo a campo, o cliente HTTP (erro da API,
2xx sem JSON, 204, queda de rede) e a máscara preservando o cursor. O menu é testado
com um documento falso (`tests/apoio/domFalso.js`) cujo `innerHTML` lança erro. A orquestração
de `paginas/*.js` e o resto do DOM não são exercitados automaticamente — ficam no checklist manual abaixo.

### 7.2 Teste de fumaça

Com a stack no ar:

```bash
./scripts/smoke-test.sh
```

O script verifica: health check, frontend, preflight CORS, cadastro, CPF duplicado, CPF inválido,
listagem, busca, atualização, `404` ao atualizar/excluir id inexistente, `405` com `Allow`,
exclusão, `404` após exclusão e rota inexistente.

### 7.3 Checklist manual

0. clicar em cada item do menu → abre a página certa, com o item marcado; no celular o menu fica no topo;
1. em Pacientes, cadastrar um paciente válido → aparece na tabela;
2. tentar CPF repetido → mensagem no campo CPF;
3. editar → formulário entra em modo edição e salva com `PUT`;
4. excluir → confirmação e remoção da tabela;
5. recarregar a página → dados continuam lá (persistidos no volume);
6. clicar duas vezes em "Cadastrar" → botão desabilita e só um `POST` sai na aba Network;
7. corrigir um dígito no meio do CPF → o cursor fica onde estava, não pula para o fim.

---

## 8. Decisões didáticas

- **Autoload próprio** em vez de Composer: mostra o que o `spl_autoload_register` faz.
- **`public/index.php` como único ponto de entrada**: `src/` e `database/` não são acessíveis pela web
  (teste: `http://localhost:8081/src/Domain/Paciente.php` devolve `404`).
- **ES Modules nativos** (`<script type="module">`): separação de arquivos sem bundler.
- **`textContent` em vez de `innerHTML`** ao montar a tabela: evita XSS.
- **Camadas explícitas** (Controller → Service → Repository): cada uma pode ser lida isoladamente.
- **Erros padronizados em JSON** com erros por campo, permitindo que o frontend destaque o input certo.
- **Sem container de injeção**: o `Bootstrap` monta o grafo de dependências à mão
  (~15 linhas) — mais fácil de ler do que uma biblioteca de DI em um projeto deste tamanho.
- **Rota com tipo** (`/pacientes/{id:int}`): `GET /pacientes/abc` responde `404` no roteador, sem abrir
  conexão nem consultar o banco. Tipo desconhecido (`{id:uuid}`) falha na inicialização, não em produção.
- **`Content-Type` sem caixa**: `Request::exigirJson()` usa `stripos`, então `Application/JSON`
  com `charset` funciona como o RFC 9110 manda (o valor do cabeçalho é *case-insensitive*).
- **CPF duplicado convive com os outros erros**: se o `cpf` é válido mas já existe, o `422` traz
  `fields.cpf` junto com os demais campos inválidos — o usuário corrige tudo de uma vez.
- **`23000` interpretado com cuidado**: `ErrorHandler` só culpa o CPF quando a mensagem do driver
  cita `cpf` **e** `unique`/`duplicate`; qualquer outra violação de integridade vira
  `409 integrity_conflict`, então um `NOT NULL` nunca aparece como "CPF já cadastrado".
- **Exceções de domínio sem HTTP**: `NotFoundException`/`ValidationException` estendem
  `RuntimeException`; só `HttpException` carrega status. O `ErrorHandler` é o único tradutor.
- **PDO preguiçoso**: `Bootstrap` passa uma fábrica de controller para o `Router`, então `/health`
  e rotas inexistentes respondem sem tocar no banco (rota errada não derruba a API se o banco cair).
- **No navegador**: trava de envio (clique duplo dispara um `POST` só), `2xx` sem JSON vira
  `ApiError` em vez de `null`, e a máscara de CPF preserva o cursor ao editar no meio do número.

### Aderência ao SOLID

| Princípio | Onde aparece                                              |
| --------- | --------------------------------------------------------- |
| **SRP**   | `Controller` (HTTP ↔ serviço), `Service` (regras), `Repository` (SQL), `Http/ErrorHandler` (exceções → JSON), `Http/PacientePresenter` (entidade → contrato), `Routes` (tabela de rotas); no frontend, `ui/formulario.js`, `ui/tabela.js` e `ui/mensagens.js` |
| **OCP**   | `Router::map()` aceita qualquer verbo (novo verbo não exige editar o roteador); hierarquia de `Exception` extensível; `PacienteRepository` aceita novas implementações |
| **LSP**   | `PacienteRepository` tem duas implementações — `PdoPacienteRepository` e o dublê `PacienteRepositoryEmMemoria` — que passam no mesmo `tests/contrato.php` (35 casos cada, incluindo ordenação e CPF único); `MethodNotAllowedException` só acrescenta dados ao contrato de `HttpException` |
| **ISP**   | `PacienteValidatorInterface` expõe só `validar()`; `PacienteRepository` expõe só as operações usadas pelo serviço — o dublê de teste implementa a interface inteira em ~80 linhas, sem stub vazio |
| **DIP**   | `Service` depende de `PacienteValidatorInterface` + `PacienteRepository`; `Cors` apenas **devolve** cabeçalhos (quem escreve é o `ResponseEmitter`); no frontend, `criarPacientesApi({ baseUrl, fetchImpl })` permite injetar o `fetch` |

O `Bootstrap` é o **composition root**: único lugar que instancia implementações concretas.
`Config` é um adaptador de variáveis de ambiente usado apenas por ele e pelo script
`bin/init-db.php` — por isso é estático e não recebe interface.

Uma divergência conhecida em relação ao livro: o `ErrorHandler` monta o payload por `instanceof`
(`ValidationException` acrescenta `fields`, `MethodNotAllowedException` acrescenta `Allow`), então
um **novo** formato de erro exige editar o handler. No livro (cap. 10), `ErroHttp` já carrega
`campos` na classe base e `traduzir()` pergunta uma única vez. O comportamento atual está fixado
em `backend/tests/grupos/erros.php` — se o handler mudar, o teste avisa.

---

## 9. Limitações (importante)

- Projeto **didático**: não há autenticação, autorização, HTTPS, rate limit nem paginação.
- CPF/RG são dados pacienteis; use apenas dados fictícios (LGPD).
- `display_errors` está desligado no container; detalhes vão para `docker compose logs backend`.
- Não use em produção sem adicionar autenticação, HTTPS, backups e *hardening* do Apache/PHP.

---

## 10. Solução de problemas

| Sintoma                                 | Causa provável / solução                                     |
| --------------------------------------- | ------------------------------------------------------------ |
| `Não foi possível conectar ao servidor` | backend parado ou porta 8081 ocupada (`docker compose ps`)   |
| Erro de CORS no console                 | origem fora de `CORS_ALLOWED_ORIGINS`                        |
| Porta 8080/8081 em uso                  | altere o mapeamento no `docker-compose.yml` e a porta em `js/config.js` |
| `localhost` fica carregando (Windows)   | o WSL pode ocupar `localhost` no IPv6; abra <http://127.0.0.1:8080> (o front chama a API no mesmo host) |
| Aberto por IP da rede dá erro de CORS   | inclua a origem (ex.: `http://192.168.0.10:8080`) em `CORS_ALLOWED_ORIGINS` |
| Alterações não aparecem                 | rebuild: `docker compose up --build`                         |
| Quero começar com banco vazio           | `docker compose down -v && docker compose up --build`        |
