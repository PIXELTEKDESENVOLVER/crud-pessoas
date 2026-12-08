# Etapa 2a — Renomear Pessoa → Paciente — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trocar "Pessoa" por "Paciente" em classes, tabela, rota, testes, mensagens e documentação, sem mudar nenhum comportamento nem acrescentar campos.

**Architecture:** Renome puro. Os testes são renomeados primeiro (e falham porque as classes, a tabela e a rota novas não existem); depois o código; depois o frontend e a documentação. Tudo entra num único commit, como pede o spec ("num commit próprio"), para a `main` nunca ter um estado em que o front chama uma rota que o back não tem.

**Tech Stack:** PHP 8.3 sem framework, SQLite/MySQL via PDO, JS ES modules; suítes próprias (`backend/tests/unidade.php`, `backend/tests/rodarIsolado.php`, `unidadeMysql.php`, `frontend/tests/rodar.js`) e `scripts/smoke-test.sh`.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (linha 2a da seção 6).

## Global Constraints

- **Sem nenhum campo novo.** O JSON de um paciente continua `{id, nome, cpf, rg, nome_genitora, criado_em}`.
- Comportamento idêntico: mesmos status HTTP, mesmo `code` de erro (`cpf_conflict`, `validation_error`, `not_found`…), mesma validação.
- Um único commit de renome.
- **Não muda:** a pasta `livro/` (é o material do professor); o nome do repositório e do projeto compose (`crud-pessoas`, `container_name`, `/var/lib/crud-pessoas`) — mudar isso troca os volumes e o link do GitHub.
- Português com concordância: "paciente" é masculino genérico ("Paciente cadastrado", "Nenhum paciente").

## Mapa do renome

| Antes | Depois |
|---|---|
| `Domain/Pessoa.php` (`Pessoa`) | `Domain/Paciente.php` (`Paciente`) |
| `Domain/PessoaValidator.php`, `PessoaValidatorInterface.php` | `Domain/PacienteValidator.php`, `PacienteValidatorInterface.php` |
| `Repository/PessoaRepository.php`, `PdoPessoaRepository.php` | `Repository/PacienteRepository.php`, `PdoPacienteRepository.php` |
| `Service/PessoaService.php` | `Service/PacienteService.php` (método `cpfPertenceAOutraPessoa` → `cpfPertenceAOutroPaciente`) |
| `Controller/PessoaController.php` | `Controller/PacienteController.php` |
| `Http/PessoaPresenter.php` | `Http/PacientePresenter.php` |
| `tests/repositorioEmMemoria.php` (`PessoaRepositoryEmMemoria`) | mesmo arquivo, classe `PacienteRepositoryEmMemoria` |
| tabela `pessoas`, `uk_pessoas_cpf`, `idx_pessoas_nome_busca` | `pacientes`, `uk_pacientes_cpf`, `idx_pacientes_nome_busca` |
| rota `/pessoas`, `/pessoas/{id:int}`, `Location: /pessoas/N` | `/pacientes`, `/pacientes/{id:int}`, `Location: /pacientes/N` |
| `'Já existe uma pessoa cadastrada com este CPF.'` | `'Já existe um paciente cadastrado com este CPF.'` |
| `'Pessoa não encontrada.'` | `'Paciente não encontrado.'` |
| `[seed] N pessoa(s) criada(s)` | `[seed] N paciente(s) criado(s)` |
| JS `pessoasApi`, `validarPessoa` | `pacientesApi`, `validarPaciente` |
| ids `#form-pessoa`, `#pessoa-id` | `#form-paciente`, `#paciente-id` |
| `'Pessoa cadastrada com sucesso.'` | `'Paciente cadastrado com sucesso.'` |
| `'1 pessoa cadastrada.'` / `` `${n} pessoas cadastradas.` `` | `'1 paciente cadastrado.'` / `` `${n} pacientes cadastrados.` `` |
| estado vazio "Nenhuma pessoa cadastrada ainda…" | "Nenhum paciente cadastrado ainda. Use o formulário acima para começar." |
| variáveis e parâmetros `$pessoa`, `pessoa`, `pessoas` | `$paciente`, `paciente`, `pacientes` |

Mensagens que já dizem "cadastro" ("Cadastro atualizado com sucesso.", "Cadastro excluído…") ficam como estão.

## Review Focus

1. Cliente antigo chamando `GET /pessoas` → 404 `route_not_found` com o JSON de erro padrão (não 500, não lista vazia). Teste em Step 1.
2. Banco que já existe com a tabela `pessoas` (volume do Docker ou `backend/var/`): a API sobe, cria `pacientes`, o seed preenche, e a tabela velha fica ignorada. Conferência no Step 7 e nota no README.
3. CPF duplicado no banco renomeado → ainda `409 cpf_conflict` (a mensagem do MySQL passa a citar `uk_pacientes_cpf`; continua contendo "cpf"). Coberto pelo contrato no MySQL.
4. Página aberta com JS antigo em cache chamando `/pessoas` → já resolvido pelo `Cache-Control: no-cache` da 1b; o smoke test confere que `api.js` servido usa `/pacientes`. Teste em Step 5.
5. Sobras do nome antigo fora de `livro/` e dos nomes do projeto. Conferência por `git grep` no Step 6.

---

### Task 1: Renome Pessoa → Paciente

**Files:** todos os arquivos com "pessoa" fora de `livro/` e `docs/`, renomeando os 8 arquivos de classe com `git mv` conforme o mapa. Principais: `backend/src/**`, `backend/database/schema.*.sql`, `backend/bin/seed.php`, `backend/tests/**`, `frontend/public/**`, `frontend/tests/**`, `frontend/package.json` (só a `description`), `scripts/smoke-test.sh`, `README.md`.

**Interfaces:**
- Produces (para as etapas 2b em diante): `App\Domain\Paciente`, `App\Repository\PacienteRepository` / `PdoPacienteRepository`, `App\Service\PacienteService` (com `MENSAGEM_CPF_DUPLICADO`), `App\Controller\PacienteController`, `App\Http\PacientePresenter`, tabela `pacientes`, rota `/pacientes`, JS `pacientesApi`, `validarPaciente`.

- [ ] **Step 1: Renomeie os testes primeiro.** Em `backend/tests/**` e `frontend/tests/**`, aplique o mapa (classes, rota, tabela, mensagens, nomes de variáveis). Acrescente em `backend/tests/casos/protocolo.php` um teste HTTP: `GET /pessoas` → status 404 e `code` `route_not_found` no corpo.

- [ ] **Step 2: Veja falhar.**
  Run: `php backend/tests/unidade.php` · Expected: erro de classe inexistente (`Paciente…` not found).
  Run: `php backend/tests/rodarIsolado.php` · Expected: falhas nas rotas `/pacientes`.
  Run: `docker compose --profile testes run --rm frontend-testes` · Expected: falha ao importar `pacientesApi` / `validarPaciente`.

- [ ] **Step 3: Renomeie o backend** (`git mv` dos 8 arquivos, depois classes, `use`, tabela e índices nos dois esquemas, `Esquema::verificar` consultando `pacientes`, rotas, `Location`, mensagens, seed, comentários e docblocks).

- [ ] **Step 4: Veja o backend passar.**
  `php backend/tests/unidade.php` → `0 falha(s)`; `php backend/tests/rodarIsolado.php` → `0 falha(s)` (inclui o 404 de `/pessoas`).

- [ ] **Step 5: Renomeie o frontend e o smoke test.** `api.js` (rotas e `pacientesApi`), `validador.js`, `paginas/*.js`, `ui/*.js`, `resumo.js`, `pacientes.html` (ids e estado vazio), `package.json`. No smoke test: rotas `/pacientes`, a verificação `form-paciente`, e uma linha nova que confere que `$FRONTEND_URL/js/api.js` contém `'/pacientes'`.
  Run: `docker compose --profile testes run --rm frontend-testes` → `0 falha(s)`.

- [ ] **Step 6: Documentação e varredura.** README: mapa de classes, rotas da API e exemplos com curl em `/pacientes`, tabela `pacientes`, e uma nota em "Dados antigos": a tabela `pessoas` de bancos anteriores é ignorada (apague `backend/var/` ou rode `docker compose down -v` para limpar).
  Run: `git grep -n -i pessoa -- . ':!livro' ':!docs'`
  Expected: só `crud-pessoas` (nome do projeto/repositório, compose, Dockerfile, entrypoint, `package.json` name) e a nota de dados antigos do README.

- [ ] **Step 7: Verificação completa em Docker.**
  - `docker compose up --build -d` **sem** `down -v` (Review Focus 2): `curl -s http://127.0.0.1:8081/pacientes` → `"total":6`.
  - `docker compose --profile testes run --rm unidade-mysql` → `0 falha(s)`.
  - `docker compose --profile testes run --rm unidade` e `testes` → `0 falha(s)`.
  - `API_URL=http://127.0.0.1:8081 FRONTEND_URL=http://127.0.0.1:8080 bash scripts/smoke-test.sh` → `todas as verificações passaram`.
  - No navegador (`http://127.0.0.1:8080/pacientes.html`): cadastrar, editar e excluir; as mensagens dizem "Paciente cadastrado com sucesso." e o contador "N pacientes cadastrados.".

- [ ] **Step 8: Commit único.**
  `git add -A backend frontend scripts README.md` · mensagem: `"Renomeia Pessoa para Paciente (classes, tabela, rota, testes e textos)"`.
