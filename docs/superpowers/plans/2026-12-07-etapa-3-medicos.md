# Etapa 3 — Médicos: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** CRUD de médicos com CRM único por UF, especialidade de lista fixa, ativar/desativar e os 409 de exclusão e de desativação, com a tela `medicos.html` funcionando.

**Architecture:** Mesmo caminho do paciente: Router → `MedicoController` → `MedicoService` → `MedicoRepository` (PDO), com `MedicoValidator` no domínio. As consultas só nascem na Etapa 4; por isso o serviço conta consultas por uma interface `ConsultasDoMedico`, que hoje tem a implementação `SemConsultas` (sempre 0) e nos testes um dublê que devolve o número que o teste quiser. A Etapa 4 troca só a implementação no `Bootstrap`.

**Tech Stack:** PHP 8.3 sem framework, PDO (SQLite e MySQL 8.4), JavaScript ES modules, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (5.2 Médico, 5.3 rotas, 5.4 tela Médicos, 5.6 testes, etapa 3).

## Global Constraints

- Sem framework e sem dependências; roda com `docker compose up --build`.
- Mensagens idênticas no PHP e no JS (copiar desta tabela).
- Usar `127.0.0.1` e não `localhost` nos testes locais (WSL segura o `::1`).
- O frontend fica dentro da imagem: depois de mudar `frontend/public`, `docker compose up --build -d frontend` antes de olhar no navegador.
- Fluxo mais rápido combinado: durante a tarefa roda só a suíte da parte mexida; todas as suítes uma vez no fim de cada tarefa; navegador só na Task 5.

### Mensagens e contrato

| Campo / caso | Regra | Mensagem |
|---|---|---|
| `nome` | Mesma regra do paciente (3–120, letras etc.) | as mesmas do paciente, com rótulo `nome` |
| `crm_numero` vazio | — | `O número do CRM é obrigatório.` |
| `crm_numero` | `^\d{4,7}$` depois de `trim` (zeros à esquerda ficam) | `O número do CRM deve ter de 4 a 7 dígitos.` |
| `crm_uf` vazio | — | `A UF do CRM é obrigatória.` |
| `crm_uf` | uma das 27 UFs, depois de `trim` + maiúsculas | `Informe uma UF válida.` |
| `especialidade` vazia | — | `A especialidade é obrigatória.` |
| `especialidade` | igual a um item da lista (depois de `trim`) | `Escolha uma especialidade da lista.` |
| `ativo` | opcional; se vier, tem de ser booleano JSON | `O campo ativo deve ser verdadeiro ou falso.` |
| CRM repetido (mesma UF) | 422 no campo `crm_numero` | `Já existe um médico com este CRM nesta UF.` |
| Excluir com consultas | `409 medico_com_consultas` | `Este médico tem consultas registradas e não pode ser excluído. Desative o cadastro.` |
| Desativar com pendentes | `409 medico_com_consultas_pendentes`, `details: {"pendentes": N}` | `Este médico tem N consulta(s) futura(s) agendada(s) ou confirmada(s). Cancele-as antes de desativar.` |
| UNIQUE do banco (corrida) | `409 crm_conflict` | a mesma do CRM repetido |

- Especialidades, nesta ordem: `Clínica Geral, Cardiologia, Pediatria, Dermatologia, Ortopedia, Ginecologia, Neurologia, Psiquiatria`.
- UFs: `AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO`.
- JSON do médico: `{id, nome, crm_numero, crm_uf, especialidade, ativo (bool), criado_em}`.
- `ativo` ausente: `true` ao criar; mantém o atual ao atualizar. A checagem de pendentes só roda na passagem `true → false`.
- Erro 409 de negócio: `{"error": {"code", "message", "details"?}}`.
- Listagem ordenada por `nome_busca`; `GET /medicos?ativos=1` traz só ativos. `GET /especialidades` → `{"data": [ ...8 nomes ]}`.

## Review Focus

1. CRM com zero à esquerda (`0123`) é guardado como veio; `12 34`, `1234a`, `12345678` dão 422; UF `sp` vira `SP`. Teste na Task 1.
2. O mesmo número em UFs diferentes é permitido; na mesma UF, recusado também ao **atualizar outro** médico, mas atualizar o próprio sem trocar o CRM passa. Teste na Task 3 (serviço) e no contrato (Task 2, `UNIQUE`).
3. `ativo` como `"true"`, `1` ou `"0"` → 422; ausente no PUT mantém o valor atual. Teste nas Tasks 1 e 3.
4. Desativar quem já está inativo, ou reativar, não consulta pendentes; só `true → false` consulta. Teste na Task 3 com o dublê contando chamadas.
5. Banco de uma etapa anterior (sem a tabela `medicos`): o `init-db` cria a tabela nova sem pedir `down -v`, e os pacientes continuam. Teste na Task 2 (esquema).

---

### Task 1: Domínio do médico

**Files:**
- Create: `backend/src/Domain/Medico.php`, `backend/src/Domain/MedicoValidator.php`, `backend/src/Domain/Especialidades.php`, `backend/src/Domain/Ufs.php`, `backend/src/Domain/RegraNome.php`
- Modify: `backend/src/Domain/PacienteValidator.php` (usa `RegraNome`)
- Test: `backend/tests/grupos/validacaoMedico.php` (registrar em `unidade.php`)

**Interfaces:**
- Produces: `Medico(?int $id, string $nome, string $crmNumero, string $crmUf, string $especialidade, bool $ativo, ?string $criadoEm = null)` com getters `id() nome() crmNumero() crmUf() especialidade() ativo() criadoEm()` e `comId(int)`; `Especialidades::TODAS` (array, ordem da tabela); `Ufs::TODAS`; `RegraNome::validar(string $nome, string $rotulo): ?string`; `MedicoValidator::validar(array $dados): ValidationResult` (normaliza `nome`, `crm_numero`, `crm_uf`, `especialidade`; `ativo` passa adiante como bool ou ausente).

- [ ] **Step 1:** testes em `validacaoMedico.php`: aceita um médico válido e normaliza (`" sp "` → `SP`, nome com espaços colapsados); cada linha da tabela de mensagens com seu texto exato; casos do Review Focus 1 e 3 (`0123` aceito e mantido; `12 34`, `1234a`, `123`, `12345678` recusados; `ativo` `"true"`, `1`, `"0"` recusados; `true`/`false` aceitos; ausente não gera erro); uma especialidade fora da lista (`cardiologia` minúscula) recusada; um erro por campo com tudo vazio → chaves `nome, crm_numero, crm_uf, especialidade`.
- [ ] **Step 2:** rodar `php backend/tests/unidade.php` → FALHA (classes não existem).
- [ ] **Step 3:** implementar. Extrair a regra de nome de `PacienteValidator` para `RegraNome` sem mudar mensagens (a suíte de paciente segue verde).
- [ ] **Step 4:** `php backend/tests/unidade.php` → tudo verde.
- [ ] **Step 5:** commit `Médico: domínio e validação (CRM, UF, especialidade, ativo)`.

### Task 2: Banco e repositório

**Files:**
- Modify: `backend/database/schema.sqlite.sql`, `backend/database/schema.mysql.sql`
- Create: `backend/src/Repository/MedicoRepository.php`, `backend/src/Repository/PdoMedicoRepository.php`
- Test: `backend/tests/contratoMedico.php` (rodar em `unidade.php` no SQLite e em `unidadeMysql.php`), `backend/tests/grupos/esquema.php`

**Interfaces:**
- Consumes: `Medico` (Task 1).
- Produces: `MedicoRepository` com `todos(bool $somenteAtivos = false): array`, `buscar(int $id): ?Medico`, `buscarPorCrm(string $numero, string $uf): ?Medico`, `criar(Medico): Medico`, `atualizar(Medico): bool`, `remover(int $id): bool`; `PdoMedicoRepository(PDO $pdo, Relogio $relogio)`.

Tabela `medicos`: `id`, `nome VARCHAR(120)`, `nome_busca VARCHAR(120)` (no MySQL `utf8mb4_bin`, como em pacientes), `crm_numero VARCHAR(7)`, `crm_uf CHAR(2)`, `especialidade VARCHAR(40)`, `ativo` (SQLite `INTEGER NOT NULL DEFAULT 1`, MySQL `TINYINT(1) NOT NULL DEFAULT 1`), `criado_em`, `atualizado_em`; `UNIQUE uk_medicos_crm (crm_numero, crm_uf)`; índice em `nome_busca`.

- [ ] **Step 1:** contrato: cria e devolve com id e `criado_em` do relógio; `ativo` volta como `bool` (não `"1"`); `0123` volta `0123`; ordena por nome sem acento (`Álvaro` antes de `Bruno`); `todos(true)` omite inativos; `buscarPorCrm` acha só com a UF certa; mesmo número em UF diferente grava; mesmo número e UF lança `PDOException` 23000; `atualizar`/`remover` de id inexistente → `false`. Esquema: num banco só com `pacientes` (esquema da 2b), `Esquema::aplicar` cria `medicos` e mantém os pacientes.
- [ ] **Step 2:** `php backend/tests/unidade.php` → FALHA.
- [ ] **Step 3:** implementar esquemas e repositório.
- [ ] **Step 4:** `php backend/tests/unidade.php` verde; `docker compose --profile testes run --rm unidade-mysql` verde.
- [ ] **Step 5:** commit `Médico: tabela e repositório nos dois bancos`.

### Task 3: Serviço, conflitos e API

**Files:**
- Create: `backend/src/Service/MedicoService.php`, `backend/src/Repository/ConsultasDoMedico.php`, `backend/src/Repository/SemConsultas.php`, `backend/src/Exception/ConflitoException.php`, `backend/src/Controller/MedicoController.php`, `backend/src/Http/MedicoPresenter.php`
- Modify: `backend/src/Routes.php`, `backend/src/Bootstrap.php`, `backend/src/Http/ErrorHandler.php`
- Test: `backend/tests/grupos/servicoMedico.php`, `backend/tests/grupos/erros.php`, `backend/tests/grupos/rotas.php`, `backend/tests/casos/medicos.php` (HTTP, registrar em `rodar.php`), `scripts/smoke-test.sh`

**Interfaces:**
- Consumes: Tasks 1–2.
- Produces: `interface ConsultasDoMedico { contarTodas(int $medicoId): int; contarPendentes(int $medicoId): int; }` (pendentes = futuras `agendada`/`confirmada`; a Etapa 4 implementa); `SemConsultas` devolve 0; `ConflitoException(string $codigo, string $mensagem, array $detalhes = [])` com `codigo()`, `detalhes()`; `MedicoService(MedicoRepository, MedicoValidator, ConsultasDoMedico)` com `listar(bool $somenteAtivos)`, `buscar`, `criar`, `atualizar`, `remover`; `Routes::register` recebe também a fábrica do `MedicoController`.

- [ ] **Step 1:** testes do serviço (SQLite em memória + dublê de `ConsultasDoMedico`): CRM repetido na mesma UF → 422 `crm_numero`; outra UF passa; atualizar o próprio sem trocar CRM passa; atualizar outro para um CRM existente → 422; 404 antes de validar; `ativo` ausente no PUT mantém; remover com `contarTodas = 2` → `ConflitoException medico_com_consultas`; desativar com `contarPendentes = 3` → `medico_com_consultas_pendentes`, `detalhes = ['pendentes' => 3]` e mensagem com "3 consulta(s)"; desativar já inativo e reativar não chamam `contarPendentes` (dublê conta chamadas). `erros.php`: `ConflitoException` → 409 com `code`, `message`, `details`; 23000 com `uk_medicos_crm` → `crm_conflict`. HTTP: CRUD de `/medicos` (201 + `Location`), 422 de CRM repetido, `?ativos=1`, `GET /especialidades` com as 8, `GET /medicos/abc` 404, `PUT` com `ativo:false` devolve `ativo:false`. Smoke: criar, listar e remover um médico.
- [ ] **Step 2:** `php backend/tests/unidade.php` e `php backend/tests/rodarIsolado.php` → FALHA.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** as duas suítes verdes; depois `docker compose --profile testes run --rm unidade`, `testes`, `unidade-mysql` e o smoke verdes.
- [ ] **Step 5:** commit `Médico: serviço com 409 de exclusão e desativação; rotas /medicos e /especialidades`.

### Task 4: Seed de médicos

**Files:**
- Modify: `backend/src/Database/Semeador.php`, `backend/bin/seed.php`
- Test: `backend/tests/grupos/semeador.php`

**Interfaces:**
- Consumes: `MedicoRepository` (Task 2).
- Produces: `Semeador(PacienteRepository, MedicoRepository)`; cada tabela é semeada só se estiver vazia, independente da outra.

8 médicos, uma especialidade cada (ordem da lista), CRMs de UFs variadas; o de Psiquiatria **inativo** (a tela mostra os dois estados).

- [ ] **Step 1:** testes: banco vazio → 40 pacientes e 8 médicos; segunda chamada não duplica; com pacientes e sem médicos, semeia só os médicos; os 8 passam no `MedicoValidator`; as 8 especialidades aparecem; exatamente 1 inativo.
- [ ] **Step 2:** FALHA. **Step 3:** implementar. **Step 4:** `php backend/tests/unidade.php` verde.
- [ ] **Step 5:** commit `Seed: 8 médicos, um por especialidade`.

### Task 5: Tela de médicos e README

**Files:**
- Modify: `frontend/public/medicos.html`, `frontend/public/js/paginas/medicos.js`, `frontend/public/js/api.js`, `frontend/public/js/formatos.js`, `frontend/public/css/style.css`, `README.md`
- Create: `frontend/public/js/validadorMedico.js`, `frontend/public/js/ui/medicos.js`
- Test: `frontend/tests/grupos/validacaoMedico.js`, `frontend/tests/grupos/api.js`, `frontend/tests/grupos/formatos.js` (registrar o grupo novo em `rodar.js`)

**Interfaces:**
- Consumes: API da Task 3.
- Produces: `medicosApi.{listar(somenteAtivos = false), buscar, criar, atualizar, remover}`, `especialidadesApi.listar()`; `formatarCrm(numero, uf)` → `CRM/SP 123456`; `validarMedico(dados)` com as mensagens da tabela; `UFS` e `ESPECIALIDADES` exportadas de `validadorMedico.js`.

Tela: formulário (Nome, Nº do CRM `inputmode="numeric" maxlength="7"`, UF `select` com as 27, Especialidade `select` preenchido por `/especialidades`), cada campo com `label`, `aria-describedby` e `<p class="erro-campo" data-erro-de=...>`; tabela Nome, CRM, Especialidade, Situação (`Ativo`/`Inativo` com cor), Ações (Editar, Desativar/Ativar, Excluir com `confirm`). Ativar/desativar faz `PUT` com os dados atuais e `ativo` trocado. Os 409 aparecem na mensagem da página com o texto da API. Contador `N médicos cadastrados.`; vazio `Nenhum médico cadastrado ainda.`; tudo por `textContent`. Recarregar a lista passa por `apenasAUltima`.

- [ ] **Step 1:** testes JS: `validarMedico` (cada mensagem da tabela, `sp` aceito, `12 34` recusado, especialidade fora da lista recusada); `formatarCrm('123456','SP')` → `CRM/SP 123456`; `medicosApi.listar(true)` chama `/medicos?ativos=1`, `listar()` chama `/medicos`; `especialidadesApi.listar()` chama `/especialidades`.
- [ ] **Step 2:** `docker compose run --rm frontend-testes` → FALHA.
- [ ] **Step 3:** implementar módulos, página e CSS.
- [ ] **Step 4:** suíte do front verde.
- [ ] **Step 5:** README: médicos na lista de melhorias, rotas `/medicos`, `?ativos=1` e `/especialidades`, tabela de regras, 409 novos nos códigos de erro, tabela `medicos` no SQL, contagens das suítes.
- [ ] **Step 6 (verificação única da etapa):** `docker compose up --build -d`; todas as suítes e o smoke verdes; no navegador em `http://127.0.0.1:8080/medicos.html`: 8 médicos (1 inativo); criar um; CRM repetido mostra o erro no campo; desativar e reativar; editar preenche os selects; excluir; 375 px sem rolagem da página.
- [ ] **Step 7:** commit `Front: tela de médicos; README`.
