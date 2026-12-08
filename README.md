# Cadastro de Pacientes — CRUD didático (frontend + backend separados)

> **Melhorias feitas neste trabalho** (sobre o projeto original do livro):
>
> - **Login** (Etapa 6): a recepção entra com e-mail e senha (`POST /login`) e recebe um token que
>   vale 8 horas; toda rota, menos `/health` e `/login`, responde `401` sem ele. A senha fica só
>   como hash (`password_hash`) e o banco guarda só o SHA-256 do token. No navegador, sem sessão
>   qualquer página leva à tela de login, e o menu mostra quem entrou e o botão **Sair**.
> - **Painel** (Etapa 5): quatro cards (consultas hoje, aguardando, faltas no mês e pacientes), a
>   agenda de hoje com ações rápidas (confirmar chegada e concluir) e um gráfico de barras por
>   especialidade feito só com `div` e CSS. Os números vêm de `GET /painel`, calculados no
>   servidor pelo relógio da clínica.
> - **Tema escuro moderno** (`frontend/public/css/style.css`), com todas as cores em variáveis CSS.
> - **Data de cadastro** exposta pela API (`criado_em`, ISO 8601 em UTC) e mostrada na tabela.
>   A data passa por todas as camadas (`Paciente` → `PdoPacienteRepository` → `PacientePresenter`) e não
>   muda na edição.
> - **Testes novos**: 2 casos de contrato do repositório (rodados no SQLite e no dublê em memória) e
>   os casos do painel (cálculo no serviço, contrato das contagens e gráfico no front).
> - **Menu lateral e uma página por tela** (Etapa 1b): Painel, Agenda, Pacientes e Médicos;
>   no celular o menu vira barra no topo.
> - **Rodar sem Docker** no Windows: `.\iniciar.ps1` (usa o servidor embutido do PHP).
> - **Dois bancos, o mesmo código** (Etapa 1a): MySQL 8.4 no Docker e SQLite local e nos testes,
>   escolhidos por `DB_DRIVER`. O SQL ficou portátil: as datas são geradas no PHP por um relógio
>   injetável, e a ordenação usa `nome_busca` (sem acento), igual nos dois bancos. O mesmo
>   contrato do repositório passa no SQLite, no dublê em memória e no MySQL.
> - **Dados de demonstração** (`bin/seed.php`): o sistema já abre com pacientes fictícios, sem
>   duplicar quando reinicia: 40 pacientes com nascimento, telefone e convênio, 8 médicos e cerca
>   de 280 consultas espalhadas entre 30 dias atrás e 14 dias à frente, sempre com algumas hoje.
> - **Ficha do paciente** (Etapa 2b): data de nascimento, telefone (com DDD) e convênio
>   (vazio = Particular). A tabela mostra Idade, Telefone e Convênio; o RG e o nome da mãe
>   continuam no formulário.
> - **Busca** (Etapa 2b): `GET /pacientes?busca=` acha por nome **sem acento** ("jose" acha
>   "José") ou por parte do CPF; na tela, a caixa de busca filtra 300 ms depois da última tecla.
> - **Médicos** (Etapa 3): cadastro com CRM (número + UF, único por estado) e especialidade de
>   uma lista fixa; ativar e desativar (inativo não recebe consulta nova, mas fica no histórico).
>   Excluir médico com consultas ou desativar médico com consultas futuras devolve `409`.
> - **Consultas e agenda** (Etapa 4): marcar em encaixes de 30 minutos (segunda a sábado, 07:00 a
>   18:30, nunca no passado), com médico ativo; confirmar a chegada, concluir, registrar falta e
>   cancelar, com regras de tempo pelo relógio da clínica. O conflito de horário é barrado em
>   **duas camadas**: o serviço avisa no campo (422) e o banco garante com `UNIQUE` mesmo com duas
>   requisições ao mesmo tempo (409). A troca de status só grava se ninguém mudou antes (`409
>   status_alterado`). Na tela de pacientes, o botão **Histórico** mostra as consultas do paciente,
>   e excluir quem tem consultas devolve `409 paciente_com_consultas`.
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

**Para entrar** (usuário de demonstração criado pelo seed): e-mail `recepcao@clinica.local`,
senha `recepcao123`. A sessão vale 8 horas e fica só nesta aba (`sessionStorage`).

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
│   │   ├── unidade.php         # runner: 524 casos, sem rede e sem banco em arquivo
│   │   ├── unidadeMysql.php    # os contratos de paciente, médico, consulta, painel e login contra o MySQL (Docker)
│   │   ├── rodarIsolado.php    # sobe uma API com banco temporário e roda a suíte HTTP
│   │   ├── rodar.php           # suíte HTTP: 119 casos
│   │   ├── contrato.php        # 22 promessas de PacienteRepository, rodadas 3×
│   │   ├── repositorioEmMemoria.php # dublê que prova o contrato sem SQL
│   │   ├── contratoConsulta.php     # promessas de ConsultaRepository (SQLite, dublê e MySQL)
│   │   ├── consultaEmMemoria.php    # dublê de consultas, com os mesmos UNIQUE do banco
│   │   ├── contratoPainel.php       # contagens do painel (SQLite e MySQL)
│   │   ├── contratoAutenticacao.php # usuários e sessões (SQLite e MySQL)
│   │   ├── assertivas.php      # micro-runner (afirmar, afirmarIgual, capturar)
│   │   ├── http.php            # cliente HTTP mínimo (sem curl)
│   │   ├── apoioHttp.php       # pedido à API, CPF novo, paciente descartável
│   │   ├── grupos/             # relógio, nome de busca, configuração, esquema, semeador, cpf, validação, ...
│   │   └── casos/              # HTTP: crud, protocolo (CORS, 405, JSON), médicos, consultas, painel e login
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
│   │   ├── rodar.js            # runner: 207 casos (cpf, validação, api, formulário, navegação, menu, formatos, última resposta, validação de médico, horários, validação de consulta, gráfico, sessão)
│   │   ├── assertivas.js       # micro-runner (afirmar, afirmarIgual, capturar)
│   │   ├── apoio/domFalso.js   # documento falso mínimo para testar o menu sem navegador
│   │   └── grupos/             # um arquivo por grupo
│   └── public/
│       ├── index.html          # Painel (cards, agenda de hoje e gráfico)
│       ├── login.html          # tela de login (sem menu)
│       ├── pacientes.html      # cadastro de pacientes
│       ├── agenda.html         # agenda do dia e nova consulta
│       ├── medicos.html        # cadastro de médicos
│       ├── css/style.css
│       └── js/
│           ├── config.js       # endereço da API
│           ├── navegacao.js    # lista de páginas e qual está aberta (puro)
│           ├── api.js          # cliente HTTP (fetch injetável; manda o token, 401 leva ao login)
│           ├── sessao.js       # token e usuário no sessionStorage
│           ├── cpf.js          # máscara e validação de CPF
│           ├── validador.js    # validação dos campos no navegador
│           ├── validadorConsulta.js # validação da consulta nova
│           ├── horarios.js     # grade de 30 min e botões permitidos por status (puro)
│           ├── grafico.js      # largura das barras do painel (puro)
│           ├── ui.js           # fachada da apresentação
│           ├── ui/
│           │   ├── formulario.js  # campos, erros e eventos
│           │   ├── tabela.js      # listagem, carregamento e ações
│           │   ├── mensagens.js   # feedback ao usuário
│           │   ├── painel.js      # cards, agenda de hoje e barras do gráfico
│           │   ├── menu.js        # menu lateral (createElement, sem innerHTML)
│           │   ├── agenda.js      # lista do dia, etiquetas de status e formulário da agenda
│           │   └── historico.js   # histórico de consultas do paciente
│           └── paginas/        # um script por página: comum (guarda do login), login, painel, pacientes, agenda, medicos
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
| `GET`    | `/health`       | Verificação de saúde (sem token) | `200`   |
| `POST`   | `/login`        | Entra: `{"email","senha"}` → token (sem token) | `200`   |
| `POST`   | `/logout`       | Sai: o token deixa de valer | `204`   |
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
| `GET`    | `/consultas`      | Lista consultas (`?data=AAAA-MM-DD`, `?medico_id=`, `?paciente_id=`, `?status=`) | `200` |
| `GET`    | `/consultas/{id}` | Busca uma consulta     | `200`   |
| `POST`   | `/consultas`      | Marca consulta (nasce `agendada`) | `201` |
| `PATCH`  | `/consultas/{id}/status` | Muda o status: `{"status":"confirmada"}` | `200` |
| `GET`    | `/painel`         | Números do dashboard para hoje e para o mês | `200` |

**Login.** Todas as rotas, menos `/health` e `/login`, pedem o cabeçalho
`Authorization: Bearer <token>`. Sem ele, com token inventado, vencido ou depois do logout:
`401 nao_autenticado` ("Faça login para continuar."). E-mail ou senha errados dão
`401 credenciais_invalidas` ("E-mail ou senha incorretos.", a mesma frase nos dois casos, para não
revelar quais e-mails existem); campos vazios dão `422` com `fields.email` e `fields.senha`.

```json
{
  "data": {
    "token": "9f2c…(64 caracteres hexadecimais)",
    "expira_em": "2026-12-08T21:00:00Z",
    "usuario": { "id": 1, "nome": "Recepção", "email": "recepcao@clinica.local" }
  }
}
```

O `.htaccess` repassa o cabeçalho `Authorization` ao PHP (o Apache o esconde por padrão ao
reescrever para `index.php`), e o `Request` também lê `REDIRECT_HTTP_AUTHORIZATION`.

Consulta não tem `PUT` nem `DELETE`: para trocar o horário, cancela e marca de novo (o
histórico fica). A consulta vem com os nomes junto, para a tela não fazer uma requisição por
linha:

```json
{
  "data": {
    "id": 12,
    "data_hora": "2026-12-08 14:30:00",
    "status": "agendada",
    "observacao": "",
    "paciente": { "id": 3, "nome": "Carla Souza" },
    "medico": { "id": 2, "nome": "Renata Albuquerque", "especialidade": "Clínica Geral" },
    "criado_em": "2026-12-08T13:00:00Z"
  }
}
```

`GET /painel` devolve tudo o que o dashboard mostra numa resposta só (a agenda de hoje vem no
mesmo formato de consulta acima):

```json
{
  "data": {
    "consultas_hoje": 21,
    "aguardando": 12,
    "realizadas_hoje": 0,
    "taxa_faltas_mes": 0.2727,
    "total_pacientes": 40,
    "agenda_hoje": [ { "id": 176, "data_hora": "2026-12-08 07:30:00", "status": "confirmada", "...": "..." } ],
    "por_especialidade": [ { "especialidade": "Cardiologia", "total": 17 }, { "especialidade": "Neurologia", "total": 16 } ]
  }
}
```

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
(este com `details.pendentes`, a quantidade de consultas que impede a desativação). A Etapa 4
acrescentou `paciente_com_consultas`, `horario_conflito` (o `UNIQUE` do banco pegou duas
consultas no mesmo horário; vem com `fields.data_hora`) e `status_alterado` (outra pessoa mudou
o status antes).

| Status | Quando acontece                                       |
| ------ | ----------------------------------------------------- |
| `400`  | JSON malformado                                       |
| `404`  | Rota ou paciente inexistente                            |
| `405`  | Método não permitido na rota (responde `Allow`)       |
| `409`  | CPF, CRM ou horário recusado pelo `UNIQUE` (corrida); excluir paciente ou médico com consultas; desativar médico com consultas futuras; status mudado por outra pessoa |
| `415`  | Corpo enviado sem `Content-Type: application/json`    |
| `422`  | Validação de campos (inclusive CPF duplicado)         |
| `500`  | Erro inesperado (detalhes apenas no log do container) |

### Exemplos com curl

```bash
# 1. entrar e guardar o token (sem jq: o sed tira o campo do JSON)
TOKEN=$(curl -s -X POST http://localhost:8081/login -H 'Content-Type: application/json' \
  -d '{"email":"recepcao@clinica.local","senha":"recepcao123"}' | sed -n 's/.*"token":"\([0-9a-f]*\)".*/\1/p')

# 2. daqui em diante, todo pedido leva o token
alias curl='curl -H "Authorization: Bearer $TOKEN"'

curl http://localhost:8081/pacientes

curl 'http://localhost:8081/pacientes?busca=jose'

curl -X POST http://localhost:8081/pacientes \
  -H 'Content-Type: application/json' \
  -d '{"nome":"Maria da Silva","cpf":"529.982.247-25","rg":"12.345.678-9","nome_genitora":"Ana da Silva","data_nascimento":"1990-05-14","telefone":"11987654321","convenio":""}'

curl -X PUT http://localhost:8081/pacientes/1 \
  -H 'Content-Type: application/json' \
  -d '{"nome":"Maria Santos","cpf":"529.982.247-25","rg":"12.345.678-9","nome_genitora":"Ana da Silva","data_nascimento":"1990-05-14","telefone":"11987654321","convenio":"Unimed"}'

curl -X DELETE http://localhost:8081/pacientes/1

curl 'http://localhost:8081/consultas?data=2026-12-08&medico_id=2'

curl -X POST http://localhost:8081/consultas \
  -H 'Content-Type: application/json' \
  -d '{"paciente_id":3,"medico_id":2,"data_hora":"2026-12-09 14:30","observacao":"retorno"}'

curl -X PATCH http://localhost:8081/consultas/12/status \
  -H 'Content-Type: application/json' \
  -d '{"status":"cancelada"}'

curl http://localhost:8081/painel

curl -X POST http://localhost:8081/logout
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

Consulta:

| Campo / regra | Regra |
| --- | --- |
| `paciente_id`, `medico_id` | Obrigatórios e existentes; o médico precisa estar **ativo** |
| `data_hora` | `AAAA-MM-DD HH:MM`; minuto 00 ou 30; segunda a sábado; das 07:00 às 18:30 (último início); nunca no passado |
| `observacao` | Opcional, até 500 caracteres |
| Conflito | Médico e paciente não podem ter duas consultas não canceladas no mesmo horário |

| Status atual | Pode virar | Regra de tempo (relógio da clínica) |
| --- | --- | --- |
| `agendada` | `confirmada` (o paciente chegou) | só no dia da consulta |
| `agendada` | `cancelada` | a qualquer momento |
| `agendada` | `faltou` | a partir do horário da consulta |
| `confirmada` | `realizada` | a partir do horário da consulta |
| `confirmada` | `cancelada` | a qualquer momento |
| `realizada`, `cancelada`, `faltou` | nada (são finais) | |

Na agenda, os botões só aparecem quando a troca vale naquele momento; quem decide é a API.

O que cada número do painel conta, sempre pelo relógio da clínica (America/Sao_Paulo):

| Número | Conta |
| --- | --- |
| `consultas_hoje` | consultas de hoje, menos as canceladas |
| `aguardando` | consultas de hoje `confirmada` (o paciente chegou e espera) |
| `realizadas_hoje` | consultas de hoje `realizada` |
| `taxa_faltas_mes` | `faltou ÷ (realizada + faltou)` no mês do calendário, em fração com 4 casas; `null` sem nenhuma das duas (a tela mostra `—`) |
| `total_pacientes` | pacientes cadastrados |
| `agenda_hoje` | todas as consultas de hoje, por hora, canceladas inclusive (como na agenda) |
| `por_especialidade` | consultas do mês do calendário inteiro (inclusive as futuras), sem as canceladas, maior primeiro e empate por nome |

No painel, as ações rápidas são só **Confirmar chegada** e **Concluir**; cancelar e registrar
falta ficam na agenda.

A validação existe **nos dois lados**, de propósito:

- no navegador (`js/validador.js`) para dar retorno rápido ao usuário;
- na API (`Domain/PacienteValidator.php`), que é a **fonte da verdade**.

Nunca confie apenas na validação do frontend: qualquer pessoa pode chamar a API diretamente.

### CORS

Como o frontend (`:8080`) e a API (`:8081`) são origens diferentes, o navegador bloqueia as chamadas
`fetch` sem autorização. A classe `Http/Cors.php` responde com:

- `Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS` (o `PATCH` é o da troca de status);
- `Access-Control-Allow-Headers: Content-Type, Authorization` (o `Authorization` leva o token do login);
- `Access-Control-Allow-Origin` apenas para as origens listadas em `CORS_ALLOWED_ORIGINS`
  (padrão: `http://localhost:8080` e `http://127.0.0.1:8080`);
- `Vary: Origin` em todas as respostas, inclusive quando a origem é negada;
- resposta `204` para o *preflight* `OPTIONS`, que não pede token (o navegador não o manda no preflight).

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

CREATE TABLE IF NOT EXISTS consultas (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id    INT NOT NULL,
    medico_id      INT NOT NULL,
    data_hora      DATETIME NOT NULL,
    horario_ativo  DATETIME NULL,
    status         VARCHAR(10) NOT NULL,
    observacao     VARCHAR(500) NOT NULL DEFAULT '',
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_consultas_medico_horario_ativo (medico_id, horario_ativo),
    UNIQUE KEY uk_consultas_paciente_horario_ativo (paciente_id, horario_ativo),
    KEY idx_consultas_data_hora (data_hora),
    CONSTRAINT fk_consultas_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes (id) ON DELETE RESTRICT,
    CONSTRAINT fk_consultas_medico FOREIGN KEY (medico_id) REFERENCES medicos (id) ON DELETE RESTRICT,
    CONSTRAINT ck_consultas_status CHECK (status IN ('agendada', 'confirmada', 'realizada', 'cancelada', 'faltou'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

**Por que `horario_ativo`?** O serviço confere o conflito antes de gravar, mas duas
recepcionistas podem marcar o mesmo horário no mesmo instante: as duas conferem, as duas veem a
vaga livre. Quem garante é o banco. `horario_ativo` recebe `data_hora` enquanto a consulta está
ativa e `NULL` quando é cancelada; os dois `UNIQUE` recusam a segunda consulta ativa no mesmo
horário, e vários `NULL` convivem num `UNIQUE` nos dois bancos (o MySQL não tem índice parcial).
Assim a vaga de uma consulta cancelada fica livre. O `ErrorHandler` traduz essa recusa em
`409 horario_conflito`. As chaves estrangeiras `RESTRICT` são a rede de segurança das exclusões:
o serviço confere antes e devolve o `409` com o código certo.

**Banco de uma etapa anterior:** não precisa de `docker compose down -v`. O `init-db` cria a
tabela `consultas` que faltar (`CREATE TABLE IF NOT EXISTS`) e o seed só preenche as tabelas que
estiverem vazias, então um banco da Etapa 3 ganha as consultas sem perder pacientes e médicos.

Nenhuma regra de negócio mudou para trocar de banco: o `PacienteService` depende só da interface
`PacienteRepository` (DIP).

---

## 7. Testando

### 7.1 Suítes automatizadas (sem PHPUnit)

```bash
docker compose --profile testes run --rm unidade           # 524 casos, sem rede e sem banco em arquivo
docker compose --profile testes run --rm unidade-mysql     # 108 casos: os contratos de paciente, médico, consulta, painel e login contra o MySQL
docker compose --profile testes run --rm testes            # 119 casos HTTP, numa API própria com banco temporário
docker compose --profile testes run --rm frontend-testes   # 207 casos do navegador, sem instalar nada
```

Ou direto na máquina, se houver `php` e `node`:

```bash
php backend/tests/unidade.php                      # unidade + contrato
php backend/tests/rodarIsolado.php                 # HTTP: sobe a API num banco temporário e apaga no fim
cd frontend && node tests/rodar.js                 # ou: bun tests/rodar.js
```

A suíte HTTP nunca roda contra o banco de demonstração: `rodarIsolado.php` sobe o servidor
embutido do PHP com um SQLite temporário e o relógio fixo (`APP_ENV=teste`), roda
`tests/rodar.php` contra ele e apaga tudo no fim, passe ou falhe. Ela também cria no banco
temporário um usuário só seu (`suite@clinica.local`) e entra com ele antes dos casos; contra outra
API, `APP_EMAIL` e `APP_SENHA` escolhem o usuário (padrão: o da recepção do seed).

| Grupo | Casos | O que prova |
| ----- | ----: | ----------- |
| `cpf` | 11 | máscara, dígitos verificadores, sequências repetidas, entradas inválidas |
| `validação` | 36 | aceita e normaliza; uma mensagem por campo, com o texto exato |
| `resultado` | 5 | `ValidationResult` é imutável e preserva o primeiro erro do campo |
| `rotas` | 24 | `{id:int}` só casa com número, tipo desconhecido falha cedo, fábrica adia o controller; rotas de consulta e 405 sem PUT/DELETE; `GET /painel` |
| `serviço` | 19 | CPF único, 404 antes de validar, atualizar sem trocar o próprio CPF |
| `erros` | 15 | 422/405/404/400/409/500, `fields`, `Allow`, `UNIQUE` de CPF e 23000 que não é CPF |
| `contrato` | 35 × 3 | as **mesmas** promessas passam no `PdoPacienteRepository` (SQLite e MySQL) e no dublê em memória, incluindo data do relógio, ordenação sem acento, mensagem de CPF duplicado e busca por nome/CPF |
| `relógio` | 4 | relógio fixo, fuso da clínica e carimbo em UTC |
| `nome de busca` | 4 | minúsculas, sem acento, espaços simples |
| `configuração` | 7 | `DB_DRIVER`, `DB_*`, `RELOGIO_FIXO` só em `APP_ENV=teste`, chaves estrangeiras no SQLite |
| `esquema` | 6 | idempotente, CPF único, recusa banco antigo com instrução; bancos da 2b e da 3 ganham as tabelas novas |
| `semeador` | 14 | seed só em tabela vazia, sem duplicar; 40 pacientes e 8 médicos válidos, um por especialidade |
| `validação de médico` | 28 | CRM, UF, especialidade da lista e `ativo` booleano, com as frases exatas |
| `serviço de médico` | 17 | CRM único por UF, `ativo` mantido no PUT, 409 de exclusão e de desativação (dublê de consultas) |
| `erros de médico` | 4 | 409 com `details`, `UNIQUE` do CRM vira `crm_conflict` (SQLite e MySQL) |
| `contrato de médico` | 18 × 2 | o `PdoMedicoRepository` no SQLite e no MySQL: `ativo` booleano, ordem sem acento, `UNIQUE` (número, UF) |
| `horário`, `status da consulta` | 8 + 22 | `Horario` só aceita `HH:MM` em data real; transições e regras de tempo |
| `validação de consulta`, `filtro de consultas` | 30 + 7 | grade de 30 min, domingo, 07:00–18:30, passado, observação, filtros da query |
| `serviço de consulta` | 25 | conflito de médico e de paciente, médico inativo, regras de tempo com dois relógios, `409 status_alterado` |
| `paciente com consultas`, `médico com consultas reais` | 5 + 3 | os 409 de exclusão e de desativação com consultas de verdade |
| `erros de consulta` | 3 | `UNIQUE` de `horario_ativo` vira `horario_conflito` (SQLite e MySQL); FK continua genérica |
| `semeador de consultas` | 14 | determinístico, na grade, status coerente com o tempo, sem conflitos, só médicos ativos |
| `painel` | 9 | "hoje" e "o mês" pelo relógio (inclusive na virada do ano), total sem canceladas, taxa de faltas com 4 casas e `null` sem base, agenda de hoje por hora |
| `autenticação` | 14 | e-mail sem caixa e sem espaços, 422 por campo, a mesma frase para e-mail desconhecido e senha errada, token guardado só como SHA-256, sessão de 8 h pelo relógio, 401 vencida e depois do logout |
| `token no cabeçalho` | 6 | `Bearer` sem caixa e com espaços, outro esquema, token vazio e o `REDIRECT_HTTP_AUTHORIZATION` do Apache |
| `contrato de autenticação` | 11 × 2 | o `PdoAutenticacaoRepository` no SQLite e no MySQL: e-mail único, a sessão vale até 1 s antes de `expira_em` e não no instante dele, outro token não entra, remover apaga a sessão |
| `contrato do painel` | 8 × 2 | as contagens do `PdoPainelRepository` no SQLite e no MySQL: bordas do dia e do mês, canceladas fora do gráfico, empate por nome, sempre `int` |
| `contrato de consulta` | 36 (34 no dublê) × 3 | o `PdoConsultaRepository` (SQLite e MySQL) e o dublê: filtros, ordem, os dois `UNIQUE`, vaga liberada ao cancelar, contagens, `RESTRICT` |

A suíte HTTP (`rodar.php`) cobre 28 testes (6 de médicos e especialidades, 3 de consultas: marcar, filtrar, conflito, troca de status, 422 e os 409 de exclusão, 1 do painel, que compara os números antes e depois de marcar e mudar consultas, e 1 do login: 401 sem token e com token inventado, `/health` aberto, senha errada, 422, token de 64 caracteres que vence em 8 h, logout e o mesmo token recusado depois, e o preflight liberando `Authorization`): health, listagem, busca por nome sem acento, criação (201 + `Location`),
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
exclusão, `404` após exclusão e rota inexistente; médicos (criar, `?ativos=1`, excluir); e
consultas sem gravar nada (`GET` com e sem `?data=`, `POST` inválido com `422`, `PATCH` de id
inexistente com `404` e o preflight liberando `PATCH`); e o painel (`GET /painel` com as sete chaves).
Antes de tudo ele confere o `401` sem token e entra com o usuário do seed (`SMOKE_EMAIL` e
`SMOKE_SENHA` trocam o usuário); depois disso, todo `curl` do script leva o token.

### 7.3 Checklist manual

00. abrir <http://127.0.0.1:8080> sem ter entrado → vai para a tela de login; "Entrar" com os campos
    vazios mostra o erro embaixo de cada um; senha errada mostra "E-mail ou senha incorretos.";
    com o usuário do seed abre o Painel, e o menu mostra "Recepção" e **Sair**; "Sair" volta ao login
    e, se você colar a URL do Painel, ele pede login de novo;
0. clicar em cada item do menu → abre a página certa, com o item marcado; no celular o menu fica no topo;
1. em Pacientes, cadastrar um paciente válido → aparece na tabela;
2. tentar CPF repetido → mensagem no campo CPF;
3. editar → formulário entra em modo edição e salva com `PUT`;
4. excluir → confirmação e remoção da tabela;
5. recarregar a página → dados continuam lá (persistidos no volume);
6. clicar duas vezes em "Cadastrar" → botão desabilita e só um `POST` sai na aba Network;
7. corrigir um dígito no meio do CPF → o cursor fica onde estava, não pula para o fim;
8. em Agenda, hoje tem consultas com etiquetas coloridas e o texto do status; o filtro de médico
   restringe a lista, e o select de médicos não tem a médica inativa;
9. marcar uma consulta → "Consulta marcada."; marcar outra no mesmo médico e horário → erro
   embaixo do Horário;
10. confirmar a chegada e cancelar → o status muda e os botões mudam junto; num domingo o
    Horário mostra "Sem horários neste dia";
11. em Pacientes, "Histórico" mostra as consultas (a mais recente em cima); excluir um paciente
    com consultas mostra o aviso de 409;
12. no Painel, os quatro cards têm números; "Confirmar chegada" numa consulta de hoje faz
    "Aguardando" subir 1 e a mensagem de sucesso aparecer;
13. o gráfico "Consultas por especialidade neste mês" mostra barras proporcionais com o número em
    texto ao lado; num celular (375 px) a página não rola para o lado.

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

- Projeto **didático**: há login (Etapa 6), mas só um perfil (recepção), sem autorização por
  papel, sem HTTPS, sem limite de tentativas de login, sem troca de senha e sem paginação.
- Sessões vencidas ficam na tabela `sessoes` até o usuário sair (não há limpeza automática);
  elas já não valem, só ocupam espaço.
- A senha do seed (`recepcao123`) é pública neste README: serve para demonstração, não para dados reais.
- CPF/RG são dados pessoais; use apenas dados fictícios (LGPD).
- `display_errors` está desligado no container; detalhes vão para `docker compose logs backend`.
- Não use em produção sem HTTPS, limite de tentativas, backups e *hardening* do Apache/PHP.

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
| Toda página volta para o login          | a sessão venceu (8 h) ou o banco foi recriado; entre de novo |
| `401` no `curl`                         | faltou `-H "Authorization: Bearer $TOKEN"` (veja os exemplos com curl) |
| Quero começar com banco vazio           | `docker compose down -v && docker compose up --build`        |
