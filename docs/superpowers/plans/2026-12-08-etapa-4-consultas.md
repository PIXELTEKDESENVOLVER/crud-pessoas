# Etapa 4 — Consultas e agenda: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** marcar consultas e mudar o status delas seguindo as regras de 5.2 (conflito em duas camadas, regras de tempo, concorrência), com a tela `agenda.html`, o "Histórico" do paciente e o seed de consultas.

**Architecture:** o mesmo caminho das outras entidades: Router → `ConsultaController` → `ConsultaService` → `ConsultaRepository` (PDO), com `Horario`, `StatusConsulta`, `ConsultaValidator` e `FiltroConsultas` no domínio. O `PdoConsultaRepository` também implementa `ConsultasDoMedico` (já existe) e `ConsultasDoPaciente` (nova). Ele substitui o `SemConsultas` no `Bootstrap` e dá ao paciente o `409 paciente_com_consultas`. O conflito de horário fica em duas camadas: o serviço faz a pré-checagem e devolve 422, e o banco guarda a regra com `UNIQUE(…, horario_ativo)`, que o `ErrorHandler` traduz em 409. A troca de status é um `UPDATE … WHERE status = :esperado`.

**Tech Stack:** PHP 8.3 sem framework, PDO (SQLite e MySQL 8.4), JavaScript ES modules, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md`: 5.1 (datas e seed), 5.2 Consulta e Paciente, 5.3 rotas, 5.4 Agenda e Pacientes, 5.6 testes, etapa 4.

## Global Constraints

- Sem framework e sem dependências. Tudo roda com `docker compose up --build`.
- O SQL tem de ser portátil. Datas e horas são calculadas no PHP e entram como parâmetro (`>= :inicio AND < :fim`). Nenhuma função de data do banco.
- `data_hora` é o horário local da clínica (America/Sao_Paulo) no formato `YYYY-MM-DD HH:MM:SS`, com os segundos sempre `00`. No SQLite é texto e no MySQL é `DATETIME`. `criado_em` e `atualizado_em` seguem em UTC ISO, como nas outras tabelas.
- As mensagens são idênticas no PHP e no JS. Copie da tabela abaixo.
- Nos testes locais, use `127.0.0.1`. Depois de mudar `frontend/public`, rode `docker compose up --build -d frontend`.
- Fluxo rápido: durante a tarefa, rode só a suíte da parte que mudou. No fim de cada tarefa, rode todas as suítes uma vez. O navegador fica só para a Task 7.
- Um banco da Etapa 3 tem de funcionar sem `docker compose down -v`: o `init-db` cria `consultas` e o seed preenche essa tabela, se estiver vazia.

### Mensagens e contrato

| Campo / caso | Regra | Mensagem |
|---|---|---|
| `paciente_id` | obrigatório; inteiro positivo (int JSON ou texto só de dígitos) | `Escolha um paciente.` |
| `paciente_id` inexistente | 422, verificado no serviço | `Paciente não encontrado.` |
| `medico_id` | obrigatório; inteiro positivo | `Escolha um médico.` |
| `medico_id` inexistente | 422, verificado no serviço | `Médico não encontrado.` |
| médico inativo | 422 em `medico_id` | `Este médico está inativo e não recebe consultas novas.` |
| `data_hora` vazio | — | `A data e o horário são obrigatórios.` |
| `data_hora` com formato ou data inválida | aceita `YYYY-MM-DD HH:MM` ou `YYYY-MM-DD HH:MM:00` | `Informe a data e o horário no formato AAAA-MM-DD HH:MM.` |
| minuto diferente de 00 e 30 | — | `Os horários são de 30 em 30 minutos (minuto 00 ou 30).` |
| domingo | — | `A clínica não atende aos domingos.` |
| antes de 07:00 ou depois de 18:30 | — | `Atendimento das 07:00 às 18:30 (último horário).` |
| no passado (`data_hora` < agora) | — | `Não é possível marcar uma consulta no passado.` |
| médico ocupado (pré-checagem) | 422 em `data_hora`; vale só para consultas não canceladas | `O médico já tem uma consulta neste horário.` |
| paciente ocupado (pré-checagem) | 422 em `data_hora`; se os dois estiverem ocupados, vence o médico | `O paciente já tem uma consulta neste horário.` |
| `observacao` | opcional; texto com `trim`; até 500 caracteres | `A observação deve ser um texto.` / `A observação pode ter no máximo 500 caracteres.` |
| UNIQUE do banco (corrida) | `409 horario_conflito`, `fields.data_hora` | `Já existe uma consulta neste horário para este médico ou paciente.` |
| `status` no PATCH ausente ou desconhecido | 422 em `status` | `Informe um status válido: agendada, confirmada, realizada, cancelada ou faltou.` |
| transição fora da tabela de 5.2 (inclui a mesma e as finais) | 422 em `status` | `Uma consulta "<atual>" não pode passar para "<novo>".` |
| confirmar fora do dia | 422 em `status` | `Só é possível confirmar a chegada no dia da consulta.` |
| `faltou` antes do horário | 422 em `status` | `Só é possível registrar a falta a partir do horário da consulta.` |
| `realizada` antes do horário | 422 em `status` | `Só é possível concluir a partir do horário da consulta.` |
| UPDATE condicional sem linhas | `409 status_alterado` | `A consulta foi alterada por outra pessoa. Recarregue a agenda.` |
| consulta inexistente | 404 | `Consulta não encontrada.` |
| filtro `data` inválido | 422 em `data` | `Informe a data no formato AAAA-MM-DD.` |
| filtro `medico_id` ou `paciente_id` sem dígitos | 422 no próprio campo | `Informe um número de identificação válido.` |
| filtro `status` desconhecido | 422 em `status` | a mesma mensagem do status do PATCH |
| excluir paciente com consultas | `409 paciente_com_consultas` | `Este paciente tem consultas registradas e não pode ser excluído.` |

- Status: `agendada, confirmada, realizada, cancelada, faltou`. Uma consulta nova nasce sempre `agendada`, e um `status` enviado no POST é ignorado.
- Transições: `agendada → confirmada | cancelada | faltou` e `confirmada → realizada | cancelada`. As regras de tempo usam o relógio da clínica: "confirmar" só vale no mesmo dia da consulta, e `faltou` ou `realizada` só valem quando `agora >= data_hora`.
- O JSON da consulta é `{id, data_hora: "2026-12-08 14:30:00", status, observacao, paciente: {id, nome}, medico: {id, nome, especialidade}, criado_em}`. A lista é ordenada por `data_hora` e depois por `id`. O `POST` devolve `201` e `Location: /consultas/{id}`. O `PATCH /consultas/{id}/status` devolve `200` com a consulta.
- Pendentes de um médico são as consultas `agendada` ou `confirmada` com `data_hora >= agora`.
- O CORS passa a ser `Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS`.

## Review Focus

1. **A vaga de uma consulta cancelada fica livre.** Depois de cancelar, dá para marcar outra consulta no mesmo médico e horário. Duas canceladas no mesmo horário convivem, porque o `NULL` repete no `UNIQUE`. Testes no contrato (Task 2) e no serviço (Task 3).
2. **Corrida entre recepcionistas.** Duas trocas de status a partir do mesmo estado: a segunda dá `409 status_alterado`, e não uma "atualização perdida". O INSERT que passa pela pré-checagem e esbarra no `UNIQUE` dá `409 horario_conflito`, e não `integrity_conflict`, inclusive com a mensagem do MySQL, que cita a chave e não as colunas. Testes no serviço (Task 3, com um repositório-armadilha) e em `erros.php` (Task 4, com a mensagem dos dois bancos).
3. **Bordas da grade.** `07:00` e `18:30` passam. `06:30`, `19:00` e `14:15` não passam, nem um domingo. Hoje às 10:00 (o relógio de teste) passa, mas 09:30 de hoje não. `2026-02-30 10:00` dá erro de formato e não vira 2 de março. Teste na Task 1.
4. **Confirmar é só no dia; concluir e faltou, só depois do horário.** Com o relógio às 10:00, a consulta das 14:00 de hoje confirma, mas não conclui. A de amanhã não confirma. Também é preciso testar os dois lados da agenda: na API (Task 3, com dois relógios no mesmo banco) e na tela, com `acoesPermitidas` (Task 6).
5. **Banco antigo e chaves estrangeiras.** Um banco da Etapa 3 ganha `consultas` sem `down -v`. Excluir pelo repositório um paciente ou médico com consultas lança `PDOException` 23000 (a `RESTRICT`), mas o serviço responde antes com o 409 certo. Testes na Task 2 (esquema e contrato) e na Task 3.

---

### Task 1: Domínio da consulta

**Files:**
- Create: `backend/src/Domain/Horario.php`, `backend/src/Domain/StatusConsulta.php`, `backend/src/Domain/Consulta.php`, `backend/src/Domain/ConsultaListada.php`, `backend/src/Domain/ConsultaValidator.php`, `backend/src/Domain/FiltroConsultas.php`
- Test: `backend/tests/grupos/consulta.php`, com `testeHorario`, `testeStatusConsulta`, `testeValidacaoConsulta` e `testeFiltroConsultas` registrados em `unidade.php`

**Interfaces:**
- Produces:
  - `Horario::de(string $texto): ?Horario`. Aceita `Y-m-d H:i` ou `Y-m-d H:i:00` e devolve `null` para formato ou data impossível, usando `DateTimeImmutable::createFromFormat` com conferência de ida e volta. Tem `valor(): string` (`Y-m-d H:i:00`), `data(): string` (`Y-m-d`) e `momento(): DateTimeImmutable` (fuso `RelogioDoSistema::FUSO`).
  - `StatusConsulta`: as constantes `AGENDADA`, `CONFIRMADA`, `REALIZADA`, `CANCELADA` e `FALTOU`, além de `TODOS` (na ordem da tabela). Tem `valido(string): bool`, `podeIr(string $de, string $para): bool` e `bloqueioDeTempo(string $para, Horario $horario, DateTimeImmutable $agora): ?string`, que devolve a mensagem da regra de tempo ou `null`.
  - `Consulta(?int $id, int $pacienteId, int $medicoId, Horario $dataHora, string $status, string $observacao = '', ?string $criadoEm = null)`, com getters de mesmo nome e `comId(int)`.
  - `ConsultaListada(Consulta $consulta, string $pacienteNome, string $medicoNome, string $medicoEspecialidade)`, com propriedades públicas `readonly`.
  - `ConsultaValidator(Relogio $relogio)`, com `validar(array $dados): ValidationResult`. Os dados normalizados são `paciente_id` (int), `medico_id` (int), `data_hora` (`Horario`) e `observacao` (string). Ele aplica as regras de formato, grade, domingo e passado da tabela.
  - `FiltroConsultas(?string $data = null, ?int $medicoId = null, ?int $pacienteId = null, ?string $status = null)`, com as propriedades públicas `readonly`. Também tem `FiltroConsultas::daQuery(array $query): FiltroConsultas`, que recebe as chaves `data`, `medico_id`, `paciente_id` e `status`, com `null` ou `''` quando ausentes. Ele lança `ValidationException` com as mensagens de filtro da tabela.

- [ ] **Step 1:** escreva os testes em `consulta.php`, usando `relogioDeTeste()` (segunda-feira, 07/12/2026, 10:00):
  - `Horario::de('2026-12-08 14:30')->valor()` é `2026-12-08 14:30:00`;
  - `Horario::de` com `2026-12-08 14:30:00` aceita, com `…:15` recusa (`null`) e com `2026-02-30 10:00` recusa;
  - o validador cobre cada linha de formato e grade da tabela, com o texto exato;
  - as bordas do Review Focus 3;
  - `paciente_id` `"3"` vira `3`, e `0`, `-1`, `"3a"` e `3.5` são recusados;
  - a observação com 501 caracteres é recusada, e com 500 (`str_repeat('é', 500)`, contando caracteres e não bytes) passa;
  - tudo vazio dá exatamente as chaves `paciente_id`, `medico_id` e `data_hora`;
  - `podeIr` cobre cada par permitido e pelo menos `agendada → realizada`, `cancelada → agendada` e `agendada → agendada` recusados;
  - `bloqueioDeTempo`: confirmar a consulta de amanhã dá a mensagem, confirmar a das 14:00 de hoje dá `null`, `faltou` e `realizada` às 14:00 de hoje dão as mensagens, às 09:30 de hoje dão `null`, e `cancelada` sempre dá `null`;
  - `FiltroConsultas::daQuery`: o caso válido preenche os campos, e `data=2026-13-01`, `medico_id=abc` e `status=feita` dão 422 com a mensagem da tabela.
- [ ] **Step 2:** rode `php backend/tests/unidade.php`. Deve FALHAR, porque as classes não existem.
- [ ] **Step 3:** implemente.
- [ ] **Step 4:** rode `php backend/tests/unidade.php`. Tudo verde.
- [ ] **Step 5:** commit `Consulta: domínio (horário, status, validação e filtro)`.

### Task 2: Tabela e repositório

**Files:**
- Modify: `backend/database/schema.sqlite.sql`, `backend/database/schema.mysql.sql`, `backend/tests/unidadeMysql.php` (apague `consultas` antes de `medicos` e `pacientes` e rode o contrato novo), `backend/tests/unidade.php`
- Create: `backend/src/Repository/ConsultaRepository.php`, `backend/src/Repository/ConsultasDoPaciente.php`, `backend/src/Repository/PdoConsultaRepository.php`, `backend/tests/consultaEmMemoria.php` (o dublê), `backend/tests/contratoConsulta.php`
- Test: `backend/tests/contratoConsulta.php` (SQLite, memória e MySQL) e `backend/tests/grupos/esquema.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `interface ConsultaRepository`, com:
    - `criar(Consulta): Consulta`, que preenche `id` e `criado_em` e grava `horario_ativo` (`NULL` se `cancelada`);
    - `buscar(int): ?Consulta`;
    - `detalhar(int): ?ConsultaListada`;
    - `listar(FiltroConsultas): ConsultaListada[]`;
    - `medicoOcupado(int $medicoId, Horario): bool` e `pacienteOcupado(int $pacienteId, Horario): bool`, que ignoram as canceladas;
    - `mudarStatus(int $id, string $esperado, string $novo): bool`, um UPDATE condicional que também acerta `horario_ativo` e `atualizado_em` e devolve `false` se nenhuma linha mudar.
  - `interface ConsultasDoPaciente { contarDoPaciente(int $pacienteId): int; }`.
  - `PdoConsultaRepository(PDO $pdo, Relogio $relogio)`, que implementa `ConsultaRepository`, `ConsultasDoMedico` e `ConsultasDoPaciente`.
  - `ConsultaRepositoryEmMemoria(Relogio $relogio, PacienteRepository $pacientes, MedicoRepository $medicos)` (dublê), que implementa as três interfaces. Os nomes vêm de `buscar()` dos repositórios recebidos. No conflito de vaga ativa, ele lança uma `PDOException` com `getCode() === '23000'` e a mensagem `UNIQUE constraint failed: consultas.horario_ativo`.
  - `contratoConsulta(ConsultaRepository&ConsultasDoMedico&ConsultasDoPaciente $repositorio, PacienteRepository $pacientes, MedicoRepository $medicos, string $onde, RelogioFixo $relogio): int`.

A tabela `consultas` tem estas colunas:

| Coluna | SQLite | MySQL |
|---|---|---|
| `id` | `INTEGER PRIMARY KEY AUTOINCREMENT` | `INT AUTO_INCREMENT PRIMARY KEY` |
| `paciente_id`, `medico_id` | `INTEGER NOT NULL REFERENCES pacientes(id) ON DELETE RESTRICT` (e `medicos(id)`) | `INT NOT NULL`, com `CONSTRAINT fk_consultas_paciente` e `fk_consultas_medico` `FOREIGN KEY … ON DELETE RESTRICT` |
| `data_hora` | `TEXT NOT NULL` | `DATETIME NOT NULL` |
| `horario_ativo` | `TEXT NULL` | `DATETIME NULL` |
| `status` | `VARCHAR(10) NOT NULL` com `CHECK (status IN (…5…))` | igual |
| `observacao` | `VARCHAR(500) NOT NULL DEFAULT ''` | igual |
| `criado_em`, `atualizado_em` | `VARCHAR(20) NOT NULL` | igual |

As chaves também valem nos dois bancos:
- `UNIQUE uk_consultas_medico_horario_ativo (medico_id, horario_ativo)`;
- `UNIQUE uk_consultas_paciente_horario_ativo (paciente_id, horario_ativo)`;
- o índice `idx_consultas_data_hora`.

O nome das chaves contém `horario_ativo` de propósito: é isso que o `ErrorHandler` procura na mensagem dos dois bancos.

- [ ] **Step 1:** escreva os testes:
  - **Contrato:**
    - `criar` devolve o id, `criado_em` do relógio e `data_hora` igual a `2026-12-08 14:30:00`;
    - `detalhar` traz os nomes do paciente e do médico e a especialidade;
    - `listar` sem filtro ordena por `data_hora` e id;
    - os filtros `data` (inclui `00:00` e exclui `00:00` do dia seguinte), `medico_id`, `paciente_id` e `status` funcionam e combinam entre si;
    - `medicoOcupado` e `pacienteOcupado` dão `true` para uma consulta ativa e `false` depois de cancelar;
    - uma segunda consulta ativa no mesmo médico e horário lança `PDOException` 23000, e o mesmo vale para o paciente;
    - depois de cancelar, a vaga grava de novo, e duas canceladas no mesmo horário convivem (Review Focus 1);
    - `mudarStatus(id, 'agendada', 'confirmada')` dá `true`, e repetir a mesma chamada dá `false`; num id inexistente também dá `false`;
    - `contarTodas` e `contarDoPaciente` contam todos os status;
    - `contarPendentes` conta `agendada` e `confirmada` com `data_hora >= agora` e não conta passadas, canceladas nem realizadas.
  - **Só no SQLite e no MySQL** (`$onde !== 'memória'`): `PacienteRepository::remover` e `MedicoRepository::remover` de quem tem consulta lançam `PDOException` 23000 (Review Focus 5).
  - **Esquema:** num banco com o esquema da Etapa 3 (pacientes e médicos com linhas), `Esquema::aplicar` cria `consultas` e mantém as linhas.
- [ ] **Step 2:** rode `php backend/tests/unidade.php`. Deve FALHAR.
- [ ] **Step 3:** implemente os esquemas, o repositório e o dublê. O filtro `data` vira `data_hora >= :inicio AND data_hora < :fim`, com o fim calculado no PHP (`+1 day`). `contarPendentes` usa `$relogio->agora()->format('Y-m-d H:i:s')`.
- [ ] **Step 4:** `php backend/tests/unidade.php` verde, e depois `docker compose --profile testes run --rm unidade-mysql` verde.
- [ ] **Step 5:** commit `Consulta: tabela com horario_ativo e repositório nos dois bancos`.

### Task 3: Serviço de consulta e os 409 com consultas reais

**Files:**
- Create: `backend/src/Service/ConsultaService.php`
- Modify: `backend/src/Service/PacienteService.php`, `backend/src/Bootstrap.php` (troca `SemConsultas` pelo `PdoConsultaRepository`, com o mesmo PDO e o `Config::relogio()`, e cria `consultaService()`)
- Delete: `backend/src/Repository/SemConsultas.php` e a assertiva dele em `servicoMedico.php`. Atualize o comentário de `ConsultasDoMedico.php`.
- Test: `backend/tests/grupos/servicoConsulta.php` (novo), `backend/tests/grupos/servico.php` (paciente)

**Interfaces:**
- Consumes: Tasks 1–2.
- Produces:
  - `ConsultaService(ConsultaRepository $consultas, PacienteRepository $pacientes, MedicoRepository $medicos, ConsultaValidator $validator, Relogio $relogio)`, com:
    - `listar(FiltroConsultas): ConsultaListada[]`;
    - `buscar(int): ConsultaListada`, que dá 404 se não achar;
    - `criar(array): ConsultaListada`;
    - `mudarStatus(int $id, array $dados): ConsultaListada`.
  - `PacienteService(PacienteRepository, PacienteValidatorInterface, ConsultasDoPaciente)`. `remover` dá 404 antes do 409.
  - `ConsultaService::MENSAGEM_HORARIO_CONFLITO`, a mensagem do 409 do banco, que o `ErrorHandler` lê.

`criar` segue esta ordem:
1. Validar com o validador.
2. Ver se o paciente e o médico existem e se o médico está ativo (422 no campo).
3. Se `data_hora` não tem erro, checar a ocupação: primeiro o médico, depois o paciente.
4. Lançar uma única `ValidationException` com todos os erros.
5. Gravar com `agendada`.

`mudarStatus` segue esta ordem:
1. 404.
2. Status válido.
3. `podeIr`.
4. `bloqueioDeTempo`.
5. `mudarStatus` no repositório. Se der `false`, lançar `ConflitoException('status_alterado', …)`.
6. Devolver `detalhar`.

- [ ] **Step 1:** escreva os testes, com um SQLite em memória compartilhado pelos três repositórios PDO, como no médico:
  - criar válido devolve `agendada` e os nomes, e um `status: 'realizada'` no corpo é ignorado;
  - paciente inexistente, médico inexistente e médico inativo dão 422 no campo certo;
  - médico ocupado dá 422 em `data_hora` com a mensagem do médico;
  - outro médico com o mesmo paciente dá a mensagem do paciente;
  - com os dois ocupados, aparece a do médico;
  - depois de cancelar, a vaga marca de novo;
  - erros de vários campos voltam juntos.
  - Para o status (Review Focus 4), use um serviço com o relógio das 10:00 e outro com o relógio das 14:30, sobre o mesmo PDO:
    - às 10:00 a consulta das 14:00 de hoje confirma, mas não conclui;
    - às 14:30 ela conclui;
    - a de amanhã não confirma;
    - `cancelada → confirmada` dá a mensagem de transição;
    - `{}` e `{"status":"feita"}` dão a mensagem de status;
    - um id inexistente dá 404.
  - Para a corrida (Review Focus 2), use um repositório-armadilha que delega ao PDO, mas cujo `buscar` devolve a consulta como `agendada` quando o banco já está `cancelada`. Isso deve lançar `ConflitoException` com o código `status_alterado`.
  - Para o paciente, em `servico.php`, passe um dublê de `ConsultasDoPaciente`:
    - com 2 consultas, `remover` lança `paciente_com_consultas` com a mensagem da tabela;
    - com 0, remove;
    - um id inexistente dá 404 sem perguntar pelas consultas.
  - Em `servicoMedico.php`, junte um caso com o `PdoConsultaRepository` real: um médico com uma consulta amanhã dá `medico_com_consultas_pendentes` com `pendentes = 1`. Depois de cancelar, a desativação passa, mas a exclusão continua com `medico_com_consultas`.
- [ ] **Step 2:** rode `php backend/tests/unidade.php`. Deve FALHAR.
- [ ] **Step 3:** implemente.
- [ ] **Step 4:** `php backend/tests/unidade.php` verde.
- [ ] **Step 5:** commit `Consulta: serviço com conflito, transições e regras de tempo; 409 do paciente com consultas`.

### Task 4: API de consultas

**Files:**
- Create: `backend/src/Controller/ConsultaController.php`, `backend/src/Http/ConsultaPresenter.php`, `backend/tests/casos/consultas.php` (registrado em `rodar.php`)
- Modify: `backend/src/Routes.php` (terceira fábrica `$consultas` e `PATCH` via `$router->map`), `backend/src/Http/Cors.php`, `backend/src/Http/ErrorHandler.php`, `backend/src/Bootstrap.php`, `backend/tests/apoioHttp.php` (cria médico e consulta descartáveis), `scripts/smoke-test.sh`
- Test: `backend/tests/grupos/rotas.php`, `backend/tests/grupos/erros.php`, `backend/tests/casos/protocolo.php` (CORS), `backend/tests/casos/consultas.php`

**Interfaces:**
- Consumes: Task 3.
- Produces:
  - `GET/POST /consultas`, `GET /consultas/{id:int}` e `PATCH /consultas/{id:int}/status`;
  - `ConsultaPresenter::toArray(ConsultaListada): array`, no formato JSON do contrato;
  - `Routes::register(Router, callable $pacientes, callable $medicos, callable $consultas)`.
- O controller monta o `FiltroConsultas::daQuery` com `$request->query(...)` das quatro chaves e não tem nenhuma regra própria.
- No `ErrorHandler`, um 23000 cuja mensagem contém `horario_ativo` vira `409 horario_conflito`, com `fields.data_hora` e a mensagem da tabela. Essa checagem vem antes do ramo genérico e depois do CPF.

- [ ] **Step 1:** escreva os testes:
  - **`rotas.php`:** as quatro rotas novas chamam a fábrica de consultas. `PATCH /consultas/1` (sem `/status`) dá 405 com `Allow: GET`. `DELETE /consultas/1` dá 405 com `Allow: GET`.
  - **`erros.php`:** a mensagem do SQLite (`UNIQUE constraint failed: consultas.medico_id, consultas.horario_ativo`) e a do MySQL (`Duplicate entry '3-2026-12-08 14:30:00' for key 'consultas.uk_consultas_medico_horario_ativo'`) dão `horario_conflito` com `fields.data_hora`. A violação de FK (`FOREIGN KEY constraint failed`) continua `integrity_conflict`.
  - **CORS:** o preflight lista `PATCH`.
  - **HTTP, com o relógio da suíte em 2026-12-07 10:00:**
    - `POST` válido para 2026-12-07 14:00 dá 201, `Location`, `status` igual a `agendada` e `paciente.nome` e `medico.especialidade` preenchidos;
    - `GET /consultas/{id}` e `GET /consultas?data=2026-12-07&medico_id=…` incluem a consulta, e com `?paciente_id=` a lista é só desse paciente;
    - `POST` repetido dá 422 com `fields.data_hora`;
    - `POST {}` dá 422 com três campos;
    - um domingo (`2026-12-13 10:00`) dá 422;
    - médico inativo dá 422;
    - `PATCH` para `confirmada` dá 200;
    - `PATCH` para `realizada` antes das 14:00 dá 422;
    - `PATCH` para `cancelada` dá 200, e repetir dá 422;
    - `PATCH /consultas/999999/status` dá 404;
    - `GET /consultas?data=07-12-2026` dá 422;
    - `DELETE /pacientes/{id}` de quem tem consulta dá `409 paciente_com_consultas`;
    - `DELETE /medicos/{id}` dá `409 medico_com_consultas`;
    - `PUT` do médico com `ativo:false` e uma consulta futura agendada dá `409 medico_com_consultas_pendentes`.
  - **Smoke (seção 13, sem gravar nada no banco de demonstração):** `GET /consultas` e `GET /consultas?data=<hoje>` dão 200, `POST /consultas {}` dá 422, `PATCH /consultas/999999/status` dá 404, e o preflight `OPTIONS /consultas/1/status` com `Origin` permitido tem `PATCH` em `Access-Control-Allow-Methods`. A seção 10 (`PATCH /pacientes` dá 405) continua.
- [ ] **Step 2:** rode `php backend/tests/unidade.php` e `php backend/tests/rodarIsolado.php`. Devem FALHAR.
- [ ] **Step 3:** implemente.
- [ ] **Step 4:** deixe as duas suítes verdes. Depois `docker compose up --build -d backend`, `docker compose --profile testes run --rm unidade`, `testes`, `unidade-mysql` e o smoke verdes.
- [ ] **Step 5:** commit `Consulta: rotas /consultas e PATCH de status; 409 horario_conflito; CORS com PATCH`.

### Task 5: Seed de consultas

**Files:**
- Modify: `backend/src/Database/Semeador.php`, `backend/bin/seed.php`
- Test: `backend/tests/grupos/semeador.php`

**Interfaces:**
- Consumes: `ConsultaRepository::criar` e `listar` (Task 2).
- Produces: `Semeador(PacienteRepository, MedicoRepository, ConsultaRepository, Relogio)`. `semear()` devolve `{pacientes, medicos, consultas}`. Cada tabela é semeada só se estiver vazia. As consultas são semeadas depois das outras duas e usam os pacientes e médicos que estiverem no banco.

Regras do gerador:
- é determinístico, sem `random`, e só depende do relógio e das listas;
- vai dos dias de `hoje − 30` a `hoje + 14`, sem domingos;
- usa só médicos ativos;
- os horários ficam na grade (07:00–18:30, minuto 00 ou 30);
- tem cerca de 1 consulta por médico ativo por dia, e 3 por médico hoje, com pelo menos uma antes e uma depois das 10:00;
- os pacientes vão em rodízio, sem repetir paciente nem médico na mesma vaga entre as não canceladas;
- o status combina com o tempo:
  - passado: `realizada`, `faltou` ou `cancelada`;
  - hoje, já passou: `realizada`, `faltou` ou `confirmada`;
  - hoje, ainda vem: `agendada` ou `confirmada`;
  - futuro: `agendada` ou `cancelada`.

Se hoje for domingo, não há consultas hoje (a clínica não abre). Isso fica comentado na classe.

- [ ] **Step 1:** escreva os testes, com `relogioDeTeste()` (segunda, 10:00):
  - num banco vazio são 40 pacientes, 8 médicos e N consultas, com N > 0;
  - a segunda chamada não duplica nada;
  - num banco com pacientes e médicos, mas sem consultas, só as consultas são semeadas (o caso do banco da Etapa 3);
  - os 5 status aparecem;
  - há pelo menos 3 consultas hoje;
  - nenhuma é de domingo ou fora da grade;
  - todas ficam entre `hoje − 30` e `hoje + 14`;
  - nenhuma é do médico inativo;
  - nenhuma passada é `agendada` ou `confirmada`, e nenhuma futura (depois de hoje) é `realizada`, `faltou` ou `confirmada`;
  - rodar duas vezes em bancos novos dá o mesmo resultado.
- [ ] **Step 2:** deve FALHAR. **Step 3:** implemente e ajuste o `seed.php`, cuja mensagem passa a ser `[seed] N paciente(s), M médico(s) e K consulta(s) criado(s)`. **Step 4:** rode `php backend/tests/unidade.php`. Verde.
- [ ] **Step 5:** commit `Seed: consultas de 30 dias atrás a 14 à frente, com algumas hoje`.

### Task 6: Tela da agenda

**Files:**
- Modify: `frontend/public/agenda.html`, `frontend/public/js/paginas/agenda.js`, `frontend/public/js/api.js`, `frontend/public/js/formatos.js`, `frontend/public/css/style.css`
- Create: `frontend/public/js/horarios.js`, `frontend/public/js/validadorConsulta.js`, `frontend/public/js/ui/agenda.js`
- Test: `frontend/tests/grupos/horarios.js` e `frontend/tests/grupos/validacaoConsulta.js`, ambos registrados em `rodar.js`; `frontend/tests/grupos/api.js`; `frontend/tests/grupos/formatos.js`

**Interfaces:**
- Consumes: a API da Task 4.
- Produces:
  - `consultasApi.listar({data, medico_id, paciente_id, status} = {})`. A query string vai nessa ordem, omite vazios e `undefined` e usa `encodeURIComponent`. Também há `buscar(id)`, `criar(dados)` e `mudarStatus(id, status)`, que faz `PATCH /consultas/{id}/status` com `{status}`.
  - Em `horarios.js`:
    - `dataLocalISO(date): string`;
    - `horariosDoDia(dataISO, agora: Date): string[]`, com `HH:MM` de 07:00 a 18:30, de 30 em 30 minutos. Devolve `[]` no domingo e em data passada. Hoje, devolve só os horários `>= agora`.
    - `acoesPermitidas(consulta, agora: Date): string[]`, com os status de destino na ordem `confirmada, realizada, faltou, cancelada` e as regras de tempo de 5.2. `data_hora` é lido como hora local.
    - `ROTULOS_DE_ACAO`: `confirmada` é `Confirmar chegada`, `realizada` é `Concluir`, `faltou` é `Registrar falta` e `cancelada` é `Cancelar`.
  - `validarConsulta({paciente_id, medico_id, data_hora, observacao})`, com as mensagens de campo da tabela (obrigatórios, formato e observação).
  - Em `formatos.js`: `rotuloStatus(status)`, que dá `Agendada`, `Confirmada`, `Realizada`, `Cancelada` ou `Faltou`; `formatarHora('2026-12-08 14:30:00')`, que dá `14:30`; e `formatarDataHoraConsulta(...)`, que dá `08/12/2026 14:30`.

A tela tem três partes.

**Barra.** Tem os campos Dia (`input type="date"`, hoje por padrão) e Médico (`Todos` mais os ativos). Os dois recarregam a lista.

**Lista do dia.** É uma tabela com as colunas Horário, Paciente, Médico (nome e especialidade), Situação e Ações.
- A situação é uma etiqueta `status status--<status>`, com o texto de `rotuloStatus`. As cores são as de 5.4: azul, amarelo, verde, cinza e vermelho.
- As ações são os botões de `acoesPermitidas`. "Cancelar" pede `confirm`.
- Os textos fixos são:
  - lista vazia: `Nenhuma consulta neste dia.`;
  - contador: `N consulta(s) neste dia.`

**Formulário "Nova consulta".**
- Os campos são Paciente (select com `GET /pacientes`), Médico (select com **exatamente** `medicosApi.listar(true)`, ou seja, `GET /medicos?ativos=1`), Data, Horário e Observação (`textarea maxlength="500"`). O Horário é um select com `horariosDoDia`, refeito quando a data muda. Se não houver horários, aparece a opção desabilitada `Sem horários neste dia`.
- Cada campo tem `label`, `aria-describedby` e `<p class="erro-campo" data-erro-de=…>`. O erro de `data_hora` aparece embaixo do select de Horário. É ali que aparecem o 422 de conflito e o `409 horario_conflito`.
- Quando o envio dá certo, a página mostra `Consulta marcada.`, limpa o formulário e recarrega a lista no dia escolhido.

**Comportamento geral.**
- O `409 status_alterado` mostra a mensagem da API e recarrega a lista.
- Tudo é montado com `createElement` e `textContent`. A lista passa por `apenasAUltima`, e o envio tem trava contra clique duplo, como em pacientes.

- [ ] **Step 1:** escreva os testes JS:
  - `horariosDoDia('2026-12-08', <segunda 07/12 10:00>)` tem 24 itens, de `07:00` a `18:30`;
  - para `2026-12-07` às 10:00, começa em `10:00`;
  - às 10:01, começa em `10:30`;
  - para `2026-12-13` (domingo) e `2026-12-06` (passado), devolve `[]`;
  - `acoesPermitidas`:
    - `agendada` hoje às 14:00, vista às 10:00, dá `['confirmada', 'cancelada']`;
    - vista às 14:00, dá `['confirmada', 'faltou', 'cancelada']`;
    - `agendada` amanhã dá `['cancelada']`;
    - `confirmada` às 14:00, vista às 14:30, dá `['realizada', 'cancelada']`;
    - os status finais dão `[]`;
  - `validarConsulta`: cada mensagem, e uma observação de 501 caracteres recusada;
  - `consultasApi.listar({data: '2026-12-07', medico_id: 3})` chama `/consultas?data=2026-12-07&medico_id=3`, e `listar()` chama `/consultas`;
  - `mudarStatus(5, 'confirmada')` faz `PATCH /consultas/5/status` com o corpo `{"status":"confirmada"}`;
  - `rotuloStatus`, `formatarHora` e `formatarDataHoraConsulta`.
- [ ] **Step 2:** rode `docker compose --profile testes run --rm frontend-testes`. Deve FALHAR.
- [ ] **Step 3:** implemente os módulos, a página e o CSS.
- [ ] **Step 4:** a suíte do front fica verde.
- [ ] **Step 5:** commit `Front: agenda com nova consulta e ações por status`.

### Task 7: Histórico do paciente, README e verificação da etapa

**Files:**
- Modify: `frontend/public/pacientes.html` (seção `#historico`, com `hidden`, `aria-live="polite"` e o botão Fechar), `frontend/public/js/ui/tabela.js` (botão `Histórico` com `aria-label="Histórico de <nome>"` e a ação `aoHistorico`), `frontend/public/js/paginas/pacientes.js`, `frontend/public/css/style.css`, `README.md`
- Create: `frontend/public/js/ui/historico.js`

**Interfaces:**
- Consumes: `consultasApi.listar({paciente_id})`, `rotuloStatus` e `formatarDataHoraConsulta` (Task 6).

Comportamento do histórico:
- O botão "Histórico" chama `GET /consultas?paciente_id=<id>` e mostra `Histórico de <nome>`.
- Cada linha tem Data e hora, Médico, Especialidade e Situação, com a etiqueta de status. A mais recente fica em cima: o cliente inverte a ordem da API.
- Lista vazia: `Nenhuma consulta registrada para este paciente.`
- Abrir o histórico de outro paciente substitui o atual e passa por `apenasAUltima`.
- O `409 paciente_com_consultas` aparece na mensagem da página, pelo `tratarErro` que já existe.

- [ ] **Step 1:** atualize o README:
  - consultas e agenda na lista de melhorias;
  - as rotas `/consultas` com os filtros, o `PATCH /consultas/{id}/status` com um exemplo de curl e o CORS com `PATCH`;
  - a tabela de regras da consulta (grade, status e tempo);
  - os códigos `paciente_com_consultas`, `horario_conflito` e `status_alterado`;
  - a tabela `consultas` com `horario_ativo` e os dois `UNIQUE`, com o porquê;
  - uma nota de que um banco da Etapa 3 não precisa de `down -v`;
  - a frase do seed;
  - as contagens das suítes;
  - o checklist manual da agenda.
- [ ] **Step 2:** implemente o histórico. Rode `docker compose --profile testes run --rm frontend-testes`. Verde.
- [ ] **Step 3 (verificação única da etapa):**
  - Rode `docker compose up --build -d`.
  - Todas as suítes (`unidade`, `testes`, `unidade-mysql`, `frontend-testes`) e o smoke (`API_URL=http://127.0.0.1:8081 FRONTEND_URL=http://127.0.0.1:8080 bash scripts/smoke-test.sh`) ficam verdes.
  - O log do backend mostra o seed criando consultas sem `down -v`.
  - No navegador, em `http://127.0.0.1:8080/agenda.html`:
    - hoje tem consultas, com as cores e os textos de status;
    - o filtro por médico funciona;
    - o select de médicos não tem a médica inativa;
    - marcar uma consulta funciona;
    - marcar de novo no mesmo horário mostra o erro embaixo do Horário;
    - confirmar e cancelar funcionam;
    - um domingo mostra `Sem horários neste dia`.
  - Em `pacientes.html`: o Histórico abre, e excluir um paciente com consultas mostra o 409.
  - Em 375 px, a página não tem rolagem horizontal.
- [ ] **Step 4:** commit `Front: histórico do paciente; README da Etapa 4`.
