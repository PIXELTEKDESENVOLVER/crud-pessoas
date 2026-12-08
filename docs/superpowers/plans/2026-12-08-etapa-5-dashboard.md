# Etapa 5: Dashboard — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `GET /painel` com os números do dia e do mês, e a página `index.html` com quatro cards, a agenda de hoje com ações rápidas e o gráfico por especialidade.

**Architecture:** Um `PainelRepository` novo faz as agregações em SQL portátil (`COUNT`, `SUM(CASE …)`, `GROUP BY`, `JOIN`) sobre intervalos `>= :inicio AND < :fim` calculados no PHP. O `PainelService` recebe o `Relogio`, calcula os intervalos de hoje e do mês, a taxa de faltas, e reaproveita `ConsultaRepository::listar` para a agenda de hoje. No front, módulos puros (gráfico, taxa, ações rápidas) testados no Node, e a página monta o DOM só com `createElement`/`textContent`.

**Tech Stack:** PHP 8.3 sem framework, PDO (SQLite e MySQL 8.4), JS ES Modules sem dependências, micro-runner de testes do projeto.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (5.1 agregações, 5.3 `/painel`, 5.4 Painel, 5.6 testes, 6 linha 5).

## Global Constraints

- Sem framework, sem Composer, sem npm com dependências, sem biblioteca de gráfico: barras com `div` e CSS (largura proporcional).
- Datas geradas no PHP, nunca por função do banco; filtros de período com parâmetros `>= :inicio AND < :fim` no formato `Y-m-d H:i:s`, fuso `America/Sao_Paulo`.
- Serviços recebem o `Relogio`; nunca `new DateTime()` direto.
- SQL só no repositório; serviço não conhece HTTP; controller só monta JSON.
- Contrato do repositório roda no SQLite em memória (`unidade`) e no MySQL (`unidade-mysql`).
- Suíte HTTP roda na API isolada com `RELOGIO_FIXO=2026-12-07 10:00` (segunda).
- Front: nada de `innerHTML`; cor sempre acompanhada de texto; `aria-live` nas mensagens.
- `/painel` (5.3): `consultas_hoje` (sem canceladas), `aguardando` (confirmadas de hoje), `realizadas_hoje`, `taxa_faltas_mes` = faltou ÷ (realizada + faltou) no mês corrente ou `null`, `total_pacientes`, `agenda_hoje` (ordenada por hora), `por_especialidade` (mês do calendário inteiro, sem canceladas). O título do gráfico diz "neste mês".
- Cards (5.4): consultas hoje, aguardando, faltas no mês, pacientes. Ações rápidas: confirmar e concluir.
- Commits terminam com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Docker no Bash: `export PATH="$PATH:/c/Program Files/Docker/Docker/resources/bin"`; usar 127.0.0.1.

## Decisões deste plano (o spec deixa abertas)

- `taxa_faltas_mes` é fração arredondada em 4 casas (`0.1667`); a tela mostra `16,7%`, e `—` quando `null`.
- `por_especialidade` é lista `[{"especialidade": "Cardiologia", "total": 5}, …]`, só especialidades com consultas, ordem `total` desc e depois nome asc.
- `agenda_hoje` traz **todas** as consultas de hoje, canceladas inclusive (igual à agenda), no formato do `ConsultaPresenter`.
- Os 3 cards da Etapa 0 (total, cadastros hoje, último cadastro) saem. `calcularResumo` fica sem uso e é apagado com `resumo.js`; `formatarDataHora` (usado em `ui/tabela.js`) vai para `formatos.js`.
- A linha da tabela de consultas sai de `ui/agenda.js` como `criarLinhaConsulta(consulta, acoes, aoMudarStatus)`; a agenda passa `acoesPermitidas`, o painel passa `acoesRapidas`.

## Review Focus

1. **Virada de mês e de ano:** com o relógio em 31/12/2026 23:30, o mês vai de `2026-12-01 00:00:00` a `2027-01-01 00:00:00`; consulta de 30/11 23:30 e de 01/01 fora. (teste no Task 2)
2. **Taxa sem base e taxa zero:** mês só com agendadas → `null`; só realizadas → `0.0`; 1 falta e 2 realizadas → `0.3333`. (Task 2)
3. **Canceladas:** fora de `consultas_hoje` e de `por_especialidade`, dentro de `agenda_hoje`. (Tasks 1 e 2)
4. **Tipos no MySQL:** `COUNT`/`SUM(CASE…)` voltam como string no PDO MySQL e `SUM` de zero linhas é `NULL`; o repositório devolve `int` sempre, inclusive com a tabela vazia. (contrato no Task 1, rodando no MySQL)
5. **Painel vazio:** banco sem consultas → cards 0, taxa `—`, agenda com "Nenhuma consulta hoje.", gráfico com "Nenhuma consulta neste mês."; `barrasPorEspecialidade([])` → `[]`. (Tasks 4 e 5)

---

### Task 1: PainelRepository (agregações portáteis) + contrato

**Files:**
- Create: `backend/src/Repository/PainelRepository.php`, `backend/src/Repository/PdoPainelRepository.php`, `backend/tests/contratoPainel.php`
- Modify: `backend/tests/unidade.php` (require + grupo `'contrato do painel: SQLite'`), `backend/tests/unidadeMysql.php` (require + `recriarTabelas` + contrato, contando casos)

**Interfaces:**
- Produces:
  - `interface PainelRepository { public function statusEntre(string $inicio, string $fim): array; public function especialidadesEntre(string $inicio, string $fim): array; public function totalPacientes(): int; }`
  - `statusEntre` → `array<string,int>` com as 5 chaves de `StatusConsulta::TODOS`, sempre presentes (0 quando não há), consultas com `data_hora >= :inicio AND < :fim`.
  - `especialidadesEntre` → `array<string,int>` especialidade ⇒ total, sem canceladas, ordem total desc, nome asc.
  - `final class PdoPainelRepository implements PainelRepository` com `__construct(PDO $pdo)`.

- [ ] **Step 1: Write the failing contract** `contratoPainel(PainelRepository $painel, ConsultaRepository $consultas, PacienteRepository $pacientes, MedicoRepository $medicos, string $onde): int` em `tests/contratoPainel.php`, usando `pacienteDeTeste` e `consultaDeTeste` (de `contratoConsulta.php`):
  - banco vazio: `statusEntre('2026-12-07 00:00:00','2026-12-08 00:00:00')` === `['agendada'=>0,'confirmada'=>0,'realizada'=>0,'cancelada'=>0,'faltou'=>0]`; `especialidadesEntre(...)` === `[]`; `totalPacientes()` === 0.
  - 2 pacientes; médicos Cardiologia, Pediatria e Dermatologia. O repositório não valida a grade (`Horario` só confere o formato), então as bordas usam 00:00 e 23:30. Consultas (status gravado direto pelo `criar`):
    - 07/12 08:00 realizada (cardio), 07/12 09:00 faltou (pedi), 07/12 11:00 confirmada (cardio), 07/12 14:00 cancelada (cardio), 07/12 15:00 agendada (pedi);
    - 08/12 00:00 agendada (cardio) — fora do dia, dentro do mês;
    - 01/12 00:00 realizada (pedi) — primeiro instante do mês, dentro;
    - 30/11 23:30 faltou (cardio) e 01/01/2027 00:00 agendada (pedi) — fora do mês;
    - 20/12 10:00 agendada (pedi); 21/12, 22/12 e 23/12 10:00 agendadas (derma).
  - dia (`2026-12-07 00:00:00` a `2026-12-08 00:00:00`): `['agendada'=>1,'confirmada'=>1,'realizada'=>1,'cancelada'=>1,'faltou'=>1]`.
  - mês (`2026-12-01 00:00:00` a `2027-01-01 00:00:00`): `['agendada'=>6,'confirmada'=>1,'realizada'=>2,'cancelada'=>1,'faltou'=>1]`.
  - `especialidadesEntre` do mês, comparado com a ordem das chaves: `['Pediatria'=>4,'Cardiologia'=>3,'Dermatologia'=>3]` (cancelada fora; empate 3 = 3 por nome).
  - `totalPacientes()` === 2; todos os valores `is_int`.

- [ ] **Step 2: Run to verify it fails** — `docker compose --profile testes run --rm unidade` → FAIL `Interface "App\Repository\PainelRepository" not found` (ou classe).
- [ ] **Step 3: Implement** `PdoPainelRepository`: `statusEntre` com `SELECT status, COUNT(*) AS total FROM consultas WHERE data_hora >= :inicio AND data_hora < :fim GROUP BY status`, mesclado em `array_fill_keys(StatusConsulta::TODOS, 0)` com `(int)`; `especialidadesEntre` com `JOIN medicos`, `status <> 'cancelada'`, `GROUP BY m.especialidade ORDER BY total DESC, m.especialidade`; `totalPacientes` com `COUNT(*)`.
- [ ] **Step 4: Run** `unidade` → PASS; `docker compose --profile testes run --build --rm unidade-mysql` → PASS (contrato do painel: mysql).
- [ ] **Step 5: Commit** `Painel: repositório com agregações portáteis e contrato (SQLite e MySQL)`.

### Task 2: Painel e PainelService

**Files:**
- Create: `backend/src/Domain/Painel.php`, `backend/src/Service/PainelService.php`, `backend/tests/grupos/painel.php`
- Modify: `backend/tests/unidade.php` (grupo `'painel' => 'testePainel'`)

**Interfaces:**
- Consumes: `PainelRepository` (Task 1); `ConsultaRepository::listar(FiltroConsultas)`; `Relogio`.
- Produces:
  - `final class Painel` com `public readonly`: `int $consultasHoje, int $aguardando, int $realizadasHoje, ?float $taxaFaltasMes, int $totalPacientes, array $agendaHoje /* ConsultaListada[] */, array $porEspecialidade /* array<string,int> */`.
  - `final class PainelService { __construct(PainelRepository $painel, ConsultaRepository $consultas, Relogio $relogio); public function resumo(): Painel; }`

- [ ] **Step 1: Write failing tests** em `grupos/painel.php` com um `PainelRepositoryFalso` (guarda os intervalos recebidos e devolve contagens fixas) e `ConsultaRepositoryEmMemoria` para a agenda:
  - relógio 2026-12-07 10:00: `statusEntre` chamado com `['2026-12-07 00:00:00','2026-12-08 00:00:00']` e `['2026-12-01 00:00:00','2027-01-01 00:00:00']`; `especialidadesEntre` com o intervalo do mês.
  - dia `{agendada 2, confirmada 3, realizada 4, cancelada 5, faltou 1}` → `consultasHoje` 10, `aguardando` 3, `realizadasHoje` 4.
  - taxa: mês `{realizada 2, faltou 1}` → `0.3333`; `{realizada 3, faltou 0}` → `0.0`; `{realizada 0, faltou 0}` → `null`.
  - relógio 2026-12-31 23:30 → mês `['2026-12-01 00:00:00','2027-01-01 00:00:00']`, dia `['2026-12-31 00:00:00','2027-01-01 00:00:00']`.
  - `agendaHoje` = ids das consultas de 07/12 em ordem de hora, incluindo a cancelada; a de 08/12 fora.
  - `totalPacientes` e `porEspecialidade` repassados como vieram.
- [ ] **Step 2: Run** `unidade` → FAIL `Class "App\Service\PainelService" not found`.
- [ ] **Step 3: Implement** `PainelService::resumo()`: dia = `agora->format('Y-m-d 00:00:00')` e `+1 day`; mês = `first day of this month` 00:00 e `first day of next month`; `consultasHoje` = soma − canceladas; taxa = `round(faltou / (realizada + faltou), 4)` ou `null`; agenda = `listar(new FiltroConsultas(data: agora->format('Y-m-d')))`.
- [ ] **Step 4: Run** `unidade` → PASS.
- [ ] **Step 5: Commit** `Painel: serviço com intervalos do dia e do mês e taxa de faltas`.

### Task 3: GET /painel (controller, presenter, rota, Bootstrap, HTTP, smoke)

**Files:**
- Create: `backend/src/Controller/PainelController.php`, `backend/src/Http/PainelPresenter.php`, `backend/tests/casos/painel.php`
- Modify: `backend/src/Routes.php` (5º parâmetro `callable $painel`, `GET /painel`), `backend/src/Bootstrap.php` (`painelService()`), `backend/tests/grupos/rotas.php`, `backend/tests/rodar.php` (require + `testePainelHttp`), `scripts/smoke-test.sh`

**Interfaces:**
- Consumes: `PainelService::resumo(): Painel` (Task 2); `ConsultaPresenter::toArray(ConsultaListada)`.
- Produces: `GET /painel` → `200 {"data": {"consultas_hoje": int, "aguardando": int, "realizadas_hoje": int, "taxa_faltas_mes": float|null, "total_pacientes": int, "agenda_hoje": [consulta…], "por_especialidade": [{"especialidade": string, "total": int}…]}}`.

- [ ] **Step 1: Write failing tests:**
  - `rotas.php`: `GET /painel` chama a fábrica do painel uma vez; `POST /painel` → 405 com `Allow: GET`; `/health` não constrói a fábrica do painel.
  - `casos/painel.php` `testePainelHttp()`, por **diferença** (o banco temporário é compartilhado com os outros casos): lê `/painel` antes; cria 1 paciente e 2 médicos (Cardiologia e Dermatologia, via `medico()` com troca); marca 07/12 10:00 (cardio) → confirma → realiza; marca 07/12 16:00 (derma) → confirma; marca 07/12 17:00 (cardio) → cancela; lê `/painel` de novo. Esperado: `total_pacientes` +1, `consultas_hoje` +2, `aguardando` +1, `realizadas_hoje` +1, `agenda_hoje` contém os 3 ids em ordem de hora, `por_especialidade` Cardiologia +1 e Dermatologia +1, `taxa_faltas_mes` é `null` ou número entre 0 e 1; cabeçalho `content-type` JSON.
  - `smoke-test.sh`: seção nova "painel" → `GET /painel` 200 com as 7 chaves.
- [ ] **Step 2: Run** `docker compose --profile testes run --rm unidade` (rotas) e `testes` → FAIL (`/painel` 404 / argumento faltando).
- [ ] **Step 3: Implement** controller `show(): Response`, presenter `toArray(Painel): array` (lista de `{especialidade,total}` a partir do mapa), rota, Bootstrap com `new PainelService(new PdoPainelRepository($pdo), new PdoConsultaRepository($pdo, $relogio), $relogio)`.
- [ ] **Step 4: Run** `unidade`, `testes` → PASS; `docker compose up -d --build` e o smoke → PASS.
- [ ] **Step 5: Commit** `Painel: GET /painel, rota, HTTP e smoke`.

### Task 4: Front — módulos puros do painel

**Files:**
- Create: `frontend/public/js/grafico.js`, `frontend/tests/grupos/grafico.js`
- Modify: `frontend/public/js/formatos.js` (+`formatarTaxa`, +`formatarDataHora` vindo de `resumo.js`), `frontend/public/js/horarios.js` (+`acoesRapidas`), `frontend/public/js/api.js` (+`criarPainelApi`, `painelApi`), `frontend/public/js/ui/tabela.js` (import de `formatos.js`), `frontend/tests/grupos/formatos.js`, `frontend/tests/grupos/horarios.js`, `frontend/tests/grupos/api.js`, `frontend/tests/rodar.js`
- Delete: `frontend/public/js/resumo.js`, `frontend/tests/grupos/resumo.js` (os casos de `formatarDataHora` mudam para `formatos.js`)

**Interfaces:**
- Produces:
  - `barrasPorEspecialidade(lista: {especialidade,total}[]): {especialidade,total,largura}[]` — `largura` = `Math.round(total / maior * 100)` (inteiro, %), mantém a ordem recebida; `[]` para lista vazia ou não-lista.
  - `formatarTaxa(taxa: number|null): string` — `null` → `'—'`; `0.1667` → `'16,7%'`; `0` → `'0,0%'`; `1` → `'100,0%'`.
  - `acoesRapidas(consulta, agora): string[]` — `acoesPermitidas` filtrado a `['confirmada','realizada']`.
  - `criarPainelApi({ baseUrl, fetchImpl }).buscar()` → `GET /painel` devolvendo `data`; `painelApi` pronto.
  - `formatarDataHora` agora exportado por `formatos.js`, mesmo comportamento.

- [ ] **Step 1: Write failing tests:**
  - grafico: `[{Pediatria,4},{Cardiologia,2},{Dermatologia,1}]` → larguras `[100, 50, 25]`; `[{X,3}]` → `[100]`; `[]` → `[]`; `null` → `[]`.
  - formatos: os quatro casos de `formatarTaxa`; os casos de `formatarDataHora` que estavam em `resumo.js`.
  - horários: agendada hoje 14:00 vista às 10:00 → `['confirmada']` (cancelar some); confirmada às 14:30 → `['realizada']`; agendada de ontem → `[]`.
  - api: `painelApi.buscar()` faz `GET http://api.teste/painel` e devolve `data`.
- [ ] **Step 2: Run** `docker compose --profile testes run --rm frontend-testes` → FAIL (export inexistente).
- [ ] **Step 3: Implement** as funções; apagar `resumo.js` e o grupo `resumo` do runner.
- [ ] **Step 4: Run** `frontend-testes` → PASS.
- [ ] **Step 5: Commit** `Front: módulos do painel (gráfico, taxa, ações rápidas, painelApi)`.

### Task 5: Front — página do painel, README e conferência

**Files:**
- Modify: `frontend/public/index.html` (4 cards, "Agenda de hoje", "Consultas por especialidade neste mês"), `frontend/public/js/ui/painel.js` (reescrito), `frontend/public/js/paginas/painel.js` (reescrito), `frontend/public/js/ui/agenda.js` (exporta `criarLinhaConsulta(consulta, acoes, aoMudarStatus)`; `renderizarLista` passa `acoesPermitidas(consulta, agora)`), `frontend/public/js/ui.js` (sai o `export * from './ui/painel.js'`), `frontend/public/css/style.css` (`.grafico`, `.grafico-barra`), `README.md`

**Interfaces:**
- Consumes: `painelApi.buscar()`, `barrasPorEspecialidade`, `formatarTaxa`, `acoesRapidas`, `mensagemDoCampo`, `criarLinhaConsulta`, `criarEtiquetaStatus` (Tasks 4 e Etapa 4).
- Produces: `ui/painel.js` com `exibirCarregando()`, `renderizarPainel(painel, aoMudarStatus, agora)`.

- [ ] **Step 1:** `index.html`: cards com ids `painel-consultas-hoje`, `painel-aguardando` (detalhe `painel-realizadas`: "N realizadas"), `painel-faltas` (taxa), `painel-pacientes`; tabela `#corpo-agenda-hoje` (colunas Hora, Paciente, Médico, Situação, Ações) com `#agenda-vazia` "Nenhuma consulta hoje."; seção `#grafico` com título "Consultas por especialidade neste mês" e `#grafico-vazio` "Nenhuma consulta neste mês.". Cada barra: rótulo (especialidade), `div` com `style.width = largura%` e o número em texto.
- [ ] **Step 2:** `paginas/painel.js`: carrega com `apenasAUltima(() => painelApi.buscar())`; ação rápida chama `consultasApi.mudarStatus`, mostra sucesso ou `mensagemDoCampo(erro, 'status')` e recarrega o painel.
- [ ] **Step 3: Run** `frontend-testes` → PASS (o refactor de `ui/agenda.js` não muda nada testado); todas as suítes: `unidade`, `testes`, `unidade-mysql --build`, `frontend-testes`; `docker compose up -d --build`; smoke.
- [ ] **Step 4: Navegador (uma vez):** `http://127.0.0.1:8080/` — cards com números do seed, agenda de hoje com "Confirmar chegada"/"Concluir" só onde vale, confirmar uma e ver "Aguardando" subir, gráfico com barras proporcionais e números, 375px sem rolagem lateral, agenda.html ainda funcionando (refactor de linha).
- [ ] **Step 5:** README: funcionalidades, rota `/painel` com exemplo JSON e curl, regras do painel (o que conta em cada número), contagens das suítes, tabela de grupos, smoke, checklist da etapa.
- [ ] **Step 6: Commit** `Front: página do painel com cards, agenda de hoje e gráfico; README da Etapa 5`.
