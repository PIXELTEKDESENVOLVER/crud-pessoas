# Design: de "Cadastro de Pessoas" para "Clínica", um sistema de recepção médica

Data: 2026-12-07 · Status: rascunho para aprovação

## 1. Intenção e porquê

Trabalho de faculdade (Programação Web): pegar o CRUD didático do livro *Programação Web, Padrões
e SOLID* e melhorá-lo. A meta do grupo é **nota 10**. A direção escolhida é transformar o cadastro
de pessoas num **sistema de clínica com foco na recepção** e com números de gestão no painel.

Por que recepção: é onde o cadastro existente faz sentido. A recepção cadastra o paciente e marca
a consulta. Num só fluxo dá para mostrar cadastro, agenda com relacionamentos e um dashboard. Um
painel só para o médico exigiria prontuário (complexo e sensível). Um painel só de gestor seria
só gráficos.

Os campos atuais (nome, CPF, RG e nome da mãe) já são a identificação de paciente usada na saúde,
e por isso viram a base de **Paciente**.

O trabalho é feito **em etapas**. Cada etapa termina com o sistema funcionando, testado e
commitado, e pode ser feita numa sessão nova a partir deste documento.

## 2. Restrições (do professor e do ambiente)

- **Sem framework.** Nada de Laravel, Symfony, React, Vue, Bootstrap, Composer ou npm com
  dependências. Só PHP 8.3, JavaScript (ES Modules), HTML, CSS, Apache e Docker.
- **A entrega roda com `docker compose up --build`.** Num clone limpo, esse comando sozinho tem
  que subir tudo: banco, API, site e dados de demonstração.
- O quadro do professor lista **SQLite, MySQL, MariaDB e Postgres**. O significado exato das notas
  anotadas ao lado não foi confirmado.
- A máquina de desenvolvimento roda PHP 8.3 local com o servidor embutido (`iniciar.ps1`) e
  SQLite. O **Docker Desktop será instalado** para testar o MySQL desde a etapa 1a. Não tem Node: os testes do frontend rodam no navegador ou no
  container `frontend-testes`.
- Dados pessoais e de saúde são fictícios (LGPD). Os dados de demonstração são inventados, com
  CPFs gerados que passam no dígito verificador.

## 3. Metas, não-metas e anti-metas

**Metas**
- Três entidades relacionadas: Paciente, Médico e Consulta.
- Agenda da recepção: marcar, confirmar chegada, concluir, cancelar e registrar falta.
- Dashboard com números do dia e do mês, agenda de hoje e gráfico por especialidade.
- Dois bancos com o mesmo código: MySQL no Docker e SQLite local e nos testes.
- Testes automatizados para cada regra nova, no mesmo estilo do projeto (sem PHPUnit).
- Extra (etapa 6): login com perfis.

**Não-metas**
- Prontuário, prescrição, exames, faturamento de convênio, notificações por SMS ou e-mail.
- SPA, roteador no cliente, bibliotecas de gráfico.
- Produção real (HTTPS, backup, hardening). O README continua dizendo que é didático.

**Anti-metas (fracasso, mesmo funcionando)**
- `docker compose up --build` quebrar num clone limpo.
- Código que o grupo não consegue explicar na apresentação.
- Quebrar a arquitetura em camadas do livro: SQL fora do repositório, HTTP dentro do serviço,
  regra de negócio no controller.
- Testes vermelhos ou removidos para "fazer passar".

## 4. Abordagens consideradas

| | Abordagem | Troca |
|---|---|---|
| **A (escolhida)** | **Dois bancos com o mesmo código**: MySQL 8.4 no Docker, SQLite local e nos testes. Os repositórios usam SQL portátil. Uma variável `DB_DRIVER` escolhe o banco. | Precisa de dois scripts de esquema e de cuidado para o SQL servir aos dois. Em troca, prova a promessa da arquitetura (DIP) e deixa desenvolver sem Docker. |
| B | Só MySQL | SQL mais simples, mas sem Docker não dá para rodar nada, e os testes rápidos sem banco somem. |
| C | Só Postgres | Mesma troca de B. O MySQL foi preferido por ser o par mais comum do PHP e por precisar só de `pdo_mysql` na imagem. Revisar se o professor confirmar que Postgres vale mais. |

Frontend: **uma página HTML por tela**, com menu comum injetado por JS. O SPA foi descartado
porque o livro recusa SPA de propósito (cap. 11) e páginas separadas são mais fáceis de explicar.

## 5. Decisões de "como"

### 5.1 Banco de dados

- `DB_DRIVER` = `sqlite` (padrão) ou `mysql`.
  - SQLite usa `DB_PATH`.
  - MySQL usa `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` e `DB_PASSWORD`.
- `Database\Connection::create()` lê a configuração e devolve o PDO certo. No SQLite continua
  ligando `foreign_keys`. No MySQL usa `charset=utf8mb4` e
  `sql_mode` com `STRICT_TRANS_TABLES`.
- Esquemas separados: `database/schema.sqlite.sql` e `database/schema.mysql.sql`, ambos
  idempotentes (`CREATE TABLE IF NOT EXISTS`). `bin/init-db.php` escolhe pelo driver.
- **Datas e horas são geradas no PHP, nunca por função do banco**, porque `strftime` e `NOW()`
  diferem entre os bancos.
  - `criado_em`/`atualizado_em`: UTC, formato ISO `YYYY-MM-DDTHH:MM:SSZ`, gravados como texto
    (`VARCHAR(20)` no MySQL).
  - `data_hora` da consulta: horário local da clínica (America/Sao_Paulo), formato
    `YYYY-MM-DD HH:MM:SS`, como texto no SQLite e `DATETIME` no MySQL.
  - Filtros de período comparam com parâmetros calculados no PHP (`>= :inicio AND < :fim`), o
    que funciona igual nos dois bancos.
- Agregações do painel em SQL portátil: `COUNT`, `SUM(CASE …)`, `GROUP BY` e `JOIN`.
- **SQL que já existe e não é portátil** precisa sair na etapa 1:
  - `ORDER BY nome COLLATE NOCASE`, que quebra no MySQL;
  - `strftime(...)` no `UPDATE`, que deve virar um valor passado pelo PHP.
- **Busca e ordenação por nome** usam uma coluna `nome_busca`, normalizada no PHP: minúsculas,
  sem acento e com espaços simples. "jose" acha "José" nos dois bancos, e o contrato do
  repositório vale igual no SQLite e no MySQL.
- **Horário**: o objeto de valor `Horario` (domínio) só aceita e só produz `Y-m-d H:i:00`. Assim
  a comparação de texto no SQLite e o `DATETIME` do MySQL se comportam igual.
- **Relógio injetado**: uma interface `Relogio` com `agora(): DateTimeImmutable` no fuso explícito
  `America/Sao_Paulo`.
  - Serviços e painel recebem o relógio, nunca chamam `new DateTime()` direto.
  - Os testes usam um relógio fixo, então não dependem do dia nem da hora em que rodam.
  - O seed também usa o relógio.
- **Dados existentes são descartados.** O banco local e o volume de antes da etapa 2 são
  recriados: `docker compose down -v`, ou apagar `backend/var/`. Não há script de migração,
  porque todos os dados são de demonstração. O README diz isso.
- Docker:
  - serviço `db` com `mysql:8.4`, volume, `healthcheck` com `mysqladmin ping`, e credenciais
    didáticas no compose;
  - `backend` com `depends_on: db: service_healthy` e `pdo_mysql` instalado no `Dockerfile`;
  - o `entrypoint.sh` roda `init-db.php` e depois `seed.php`.
- `bin/seed.php`: só insere se as tabelas estiverem vazias. Cria cerca de 8 médicos em
  especialidades diferentes, 40 pacientes e consultas espalhadas entre 30 dias atrás e 14 dias à
  frente, sempre com algumas **hoje**, em vários status. Assim o dashboard já abre cheio. Roda no
  Docker sempre, e localmente com `php backend/bin/seed.php`.

### 5.2 Entidades e regras

**Paciente** (evolução de `Pessoa`). A tabela `pessoas` vira `pacientes`, as classes viram
`Paciente*` e a rota vira `/pacientes`. Não há compatibilidade com `/pessoas`.

| Campo | Regra |
|---|---|
| nome, cpf, rg, nome_genitora | Regras atuais mantidas (CPF com dígito verificador e único). |
| data_nascimento | Obrigatória, `YYYY-MM-DD`, não pode ser futura nem ter mais de 130 anos. |
| telefone | Obrigatório. Guardado só com dígitos: 10 ou 11 dígitos com DDD. Exibido com máscara. |
| convenio | Opcional, até 60 caracteres. Vazio é exibido como "Particular". |
| criado_em, atualizado_em | Gerados no PHP (5.1). |

- Busca: `GET /pacientes?busca=` procura no nome (sem diferenciar maiúsculas) ou nos dígitos
  do CPF.
- Excluir um paciente com consultas devolve `409 paciente_com_consultas`.

**Médico**

| Campo | Regra |
|---|---|
| nome | Mesma regra de nome do paciente. |
| crm_numero | 4 a 7 dígitos. |
| crm_uf | Uma das 27 UFs. O par (crm_numero, crm_uf) é único (`422` no serviço, `UNIQUE` no banco). |
| especialidade | Uma de uma lista fixa no domínio: Clínica Geral, Cardiologia, Pediatria, Dermatologia, Ortopedia, Ginecologia, Neurologia e Psiquiatria. |
| ativo | Booleano. Médico inativo não recebe consulta nova, mas mantém o histórico. |

- Excluir um médico com consultas devolve `409 medico_com_consultas`. O caminho certo é
  desativar.
- Desativar um médico que ainda tem consultas futuras `agendada` ou `confirmada` devolve
  `409 medico_com_consultas_pendentes`, com a quantidade. A recepção cancela essas consultas
  antes.
- **Exclusões checam antes no serviço** (paciente e médico) para devolver o código certo. A
  chave estrangeira `RESTRICT` é só rede de segurança: no MySQL ela gera o erro 23000/1451, que
  o `ErrorHandler` traduziria como `integrity_conflict` genérico.

**Consulta**

| Campo | Regra |
|---|---|
| paciente_id, medico_id | Obrigatórios, com chave estrangeira `RESTRICT`. O médico precisa estar ativo. |
| data_hora | Encaixes fixos de **30 minutos** (minuto 00 ou 30), de segunda a sábado, das 07:00 às 18:30 (último início). Uma consulta nova não pode estar no passado. |
| status | `agendada`, `confirmada` (o paciente chegou), `realizada`, `cancelada` ou `faltou`. |
| observacao | Opcional, até 500 caracteres. |

Regras de conflito, ignorando consultas `cancelada`:
- o médico não pode ter duas consultas no mesmo horário;
- o paciente não pode ter duas consultas no mesmo horário.

As regras de conflito ficam em duas camadas:
- **Serviço:** faz a pré-checagem e devolve `422` com o erro no campo `data_hora`.
- **Banco:** garante a regra mesmo com duas requisições ao mesmo tempo.
  - A coluna `horario_ativo` recebe `data_hora` quando a consulta está ativa e `NULL` quando é
    cancelada.
  - Ela tem `UNIQUE(medico_id, horario_ativo)` e `UNIQUE(paciente_id, horario_ativo)`. Os dois
    bancos aceitam vários `NULL` num `UNIQUE`, e por isso não precisa de índice parcial (o MySQL
    não tem).
  - O `ErrorHandler` traduz esse 23000 em `409 horario_conflito`, do mesmo jeito que já faz com
    o CPF.

Transições de status permitidas. Qualquer outra devolve `422`:

| Status atual | Pode virar | Regra de tempo (pelo relógio da clínica) |
|---|---|---|
| agendada | confirmada | só no dia da consulta |
| agendada | cancelada | a qualquer momento |
| agendada | faltou | só a partir do horário da consulta |
| confirmada | realizada | só a partir do horário da consulta |
| confirmada | cancelada | a qualquer momento |
| realizada, cancelada, faltou | nada (são finais) | |

- A troca de status é feita com `UPDATE ... WHERE id = :id AND status = :esperado`. Se nenhuma
  linha mudar, alguém alterou antes, e a API devolve `409 status_alterado`. Isso evita
  "atualização perdida" entre duas recepcionistas.
- **Não há remarcação nem `DELETE` de consulta.** Para trocar horário, cancela e marca de novo.
  Cancelar preserva o histórico.

### 5.3 API (mesmo contrato de erros do projeto)

| Método | Rota | O que faz |
|---|---|---|
| GET/POST | `/pacientes` | Lista (com `?busca=`) e cria. |
| GET/PUT/DELETE | `/pacientes/{id:int}` | Busca, atualiza e remove. |
| GET/POST | `/medicos` | Lista (com `?ativos=1`) e cria. |
| GET/PUT/DELETE | `/medicos/{id:int}` | Busca, atualiza (inclui `ativo`) e remove. |
| GET | `/especialidades` | Lista fixa, para os selects. |
| GET/POST | `/consultas` | Lista com filtros `?data=YYYY-MM-DD`, `?medico_id=`, `?paciente_id=` e `?status=`, e cria. |
| GET | `/consultas/{id:int}` | Busca. |
| PATCH | `/consultas/{id:int}/status` | Muda o status. Corpo: `{"status":"confirmada"}`. |
| GET | `/painel` | Números do dashboard (abaixo). |

- A consulta na resposta traz os nomes junto: `paciente: {id, nome}` e
  `medico: {id, nome, especialidade}`. O frontend não precisa fazer N requisições.
- O CORS passa a aceitar `PATCH`.

`/painel` devolve, para "hoje" no fuso da clínica:
- `consultas_hoje`: total sem as canceladas;
- `aguardando`: confirmadas de hoje;
- `realizadas_hoje`;
- `taxa_faltas_mes`: faltou ÷ (realizada + faltou) no mês corrente, ou `null` sem base;
- `total_pacientes`;
- `agenda_hoje`: consultas de hoje ordenadas por hora;
- `por_especialidade`: consultas do **mês do calendário inteiro** (inclui as futuras do mês), sem
  as canceladas, agrupadas. O título do gráfico diz "neste mês".

### 5.4 Frontend

- Páginas:
  - `index.html` (Painel)
  - `agenda.html`
  - `pacientes.html`
  - `medicos.html`
  - `login.html` (etapa 6)
- Cada página tem seu `js/paginas/<pagina>.js`. Os módulos de API, CPF, validação e mensagens
  continuam compartilhados.
- **Menu lateral** gerado por `js/ui/menu.js` (com `createElement`, sem `innerHTML`), com a
  página atual marcada. Em tela estreita, o menu vira barra superior.
- Mantém o tema escuro atual e as variáveis CSS.
- **Agenda**:
  - escolha do dia (padrão hoje) e filtro por médico;
  - lista de horários do dia com botões de ação conforme o status;
  - formulário de nova consulta com selects de paciente e médico, data e um select de horários
    de 30 em 30 minutos;
  - erro de conflito mostrado no campo de horário.
- **Pacientes**:
  - o formulário e a tabela atuais, mais os campos novos;
  - a busca;
  - a idade calculada na tabela;
  - o botão "Histórico", que mostra as consultas do paciente usando `GET /consultas?paciente_id=`.
- **Agenda**: os botões de ação só aparecem quando a transição é válida naquele momento,
  seguindo as regras de tempo de 5.2. A API é quem decide, e a tela só esconde o que não vale.
- **Médicos**: formulário, tabela, CRM exibido como `CRM/UF 123456` e botão para ativar ou
  desativar.
- **Painel**:
  - quatro cards (consultas hoje, aguardando, faltas no mês, pacientes);
  - "Agenda de hoje" com ações rápidas de confirmar e concluir;
  - gráfico de barras por especialidade feito com `div` e CSS (largura proporcional).
- Status com cores fixas:
  - agendada: azul
  - confirmada: amarelo
  - realizada: verde
  - cancelada: cinza
  - faltou: vermelho
- Acessibilidade mantida: `label` em todos os campos, `aria-live` nas mensagens e cor sempre
  acompanhada de texto.

### 5.5 Login (etapa 6, extra)

**Base, que é o que entra:** um perfil só, o da recepção.
- Tabela `usuarios`: email único, `senha_hash` (`password_hash`) e nome.
- Tabela `sessoes`: hash SHA-256 do token, `usuario_id` e `expira_em` (8 h).
- `POST /login` devolve um token aleatório (`random_bytes`). O frontend guarda em
  `sessionStorage` e envia `Authorization: Bearer …`. Isso evita cookie entre portas e
  `Allow-Credentials`.
- `POST /logout` apaga a sessão.
- Todas as rotas exceto `/health` e `/login` exigem token (`401`). Sem token, o site manda para
  `login.html`.
- O `Cors.php` precisa liberar `Authorization` em `Allow-Headers` (além do `PATCH` em
  `Allow-Methods`). Sem isso, todo preflight falha.
- O seed cria `recepcao@clinica.local`, com a senha didática documentada no README.
- Os testes HTTP fazem login antes.
- Limitações didáticas (citar no README): não há limpeza de sessões expiradas nem limite de
  tentativas no `/login`.

**Bônus, só se sobrar tempo:** o perfil `medico`.
- `medico_id` é obrigatório quando `perfil='medico'`, com `CHECK` no banco.
- O médico vê só a própria agenda e só marca `realizada` nas próprias consultas.
- O controller passa o usuário logado (o "ator") ao serviço, e a **regra fica no serviço**.
- Cadastros e `/painel` ficam com a recepção (`403` para o médico).

### 5.6 Testes (mesmo estilo: assertivas próprias, sem PHPUnit)

- Unidade:
  - validadores de cada entidade;
  - regras de conflito, de transição de status e de tempo no serviço, com repositórios em
    memória e relógio fixo;
  - roteamento das rotas novas;
  - cálculo do painel.
- **Contrato por repositório**, rodado no SQLite em memória e no dublê em memória.
  - Vale para os repositórios de paciente e de consulta.
  - No médico, basta o SQLite: o dublê só existe onde o serviço tem regras para testar.
  - Se o MySQL ficar na entrega, o mesmo contrato também roda contra o MySQL num serviço de
    teste do compose. Isso é **obrigatório** a partir da etapa 1, não opcional.
- **HTTP: a suíte roda contra um backend de teste com banco próprio e vazio**, nunca contra o
  banco de demonstração.
  - O script `tests/rodarIsolado.php` sobe a própria API com `php -S` e um SQLite temporário,
    roda a suíte e apaga tudo no fim. É o mesmo comando no Windows e no container de teste do
    compose, e não precisa de um serviço extra.
  - Assim os casos podem criar consultas sem `DELETE` e checar valores exatos do `/painel`.
  - O relógio da API de teste pode ser fixado por variável de ambiente (`RELOGIO_FIXO`), aceita
    **só** quando `APP_ENV=teste`.
- Frontend: módulos puros (máscara de telefone, idade, horários de 30 min, cálculo do gráfico).
- Regra de etapa: todas as suítes verdes antes do commit.

## 6. Etapas

Cada etapa termina com: suítes verdes, conferência no navegador, README atualizado e um commit.

| # | Etapa | Pronto quando |
|---|---|---|
| 0 | Arrumar a casa | O trabalho do painel e do tema escuro está na `main` e no GitHub, e este documento está commitado. |
| 1a | **Base: banco e relógio** | A configuração de banco funciona; o SQL não portátil existente sai; `nome_busca`; datas geradas no PHP; `Relogio` injetado; backend de teste separado para a suíte HTTP; seed mínimo. Se o MySQL ficar: serviço `db` no compose e o contrato rodando contra ele **numa máquina com Docker** já nesta etapa. |
| 1b | **Base: telas** | Menu lateral e as 4 páginas, com as vazias marcadas "em construção". |
| 2a | **Renomear** | Pessoa vira Paciente (classes, tabela, rota e testes), **sem nenhum campo novo**, num commit próprio. |
| 2b | **Pacientes** | Campos novos com validação nos dois lados; busca sem acento; idade na tabela; seed de pacientes. |
| 3 | **Médicos** | CRUD, CRM único, especialidade da lista, ativar e desativar, e os 409 de exclusão e de desativação. |
| 4 | **Consultas e agenda** | Criar e mudar status com as regras de 5.2 (conflito em duas camadas, tempo e concorrência); tela da agenda; histórico do paciente; seed de consultas. |
| 5 | **Dashboard** | `/painel` e a página com cards, agenda de hoje com ações rápidas e gráfico por especialidade. |
| 6 | **Login** (extra) | Base de 5.5. O perfil médico é bônus. Pode ser cortada sem afetar o resto. |
| 7 | **Entrega** | `docker compose up --build` num clone limpo; suítes rodando nos containers; README com "o que melhoramos e por quê"; roteiro curto de apresentação. |

## 7. Deixado para quem implementar

- Nomes internos de classes e métodos, seguindo o padrão em português do projeto.
- O visual exato de cada tela, dentro do tema escuro e das cores de status de 5.4.
- Quais casos de teste além dos listados.
- A lista exata de dados do seed, desde que cubra todos os status e tenha consultas hoje.
- Se a idade e a máscara de telefone ficam em módulos próprios ou num módulo `formatos.js`.

## 8. Revisão (Goldfish: arquitetura, escopo e prontidão)

Incorporado nesta versão:
- conflito de horário garantido também no banco (`horario_ativo`);
- troca de status com checagem do status esperado;
- objeto `Horario` e `Relogio` injetado;
- `nome_busca` sem acento e remoção do SQL que só funciona no SQLite;
- regras de tempo nas transições;
- desativação de médico com consultas pendentes;
- exclusão checada no serviço;
- CORS com `Authorization`;
- regra de perfil no serviço;
- suíte HTTP com banco próprio;
- dados antigos descartados;
- "mês" como mês do calendário;
- remarcação cortada;
- login reduzido a um perfil (médico como bônus);
- etapa 1 dividida em duas, e a troca de nome num commit próprio;
- histórico do paciente.

**Decidido pelo grupo (2026-12-07): o MySQL fica.** O Docker Desktop será instalado na máquina
de desenvolvimento, e o MySQL é testado desde a etapa 1a, com o contrato dos repositórios
rodando contra ele. O SQLite continua para os testes rápidos e para rodar sem Docker.
