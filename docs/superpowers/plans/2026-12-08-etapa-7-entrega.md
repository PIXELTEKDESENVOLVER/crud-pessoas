# Etapa 7: Entrega — Implementation Plan

**Goal:** provar que a entrega roda num clone limpo e documentar o que melhoramos e por quê, com um roteiro de apresentação.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (seção 6, linha da Etapa 7).

## Global Constraints

- `docker compose up --build` num clone limpo sobe banco, API, site e dados de demonstração.
- Suítes rodando nos containers: `unidade`, `testes`, `unidade-mysql`, `frontend-testes`.
- README com "o que melhoramos e por quê"; roteiro curto de apresentação.

### Task 1: Clone limpo

- [x] `git clone` do GitHub numa pasta temporária; `docker compose -p clone-limpo up -d --build` com volume novo.
- [x] Esperado: backend `healthy`, smoke "todas as verificações passaram", `POST /login` com o usuário do seed devolve token.
- [x] As quatro suítes no clone: 526 / 119 / 108 / 207, 0 falhas.
- [x] `down -v` só do projeto `clone-limpo`; a stack principal volta com o volume dela intacto.

### Task 2: README e roteiro

- [x] Topo do README: o que é, como rodar e entrar, e a tabela "O que melhoramos e por quê" (uma linha por melhoria, com o motivo).
- [x] `docs/apresentacao.md`: problema, demonstração passo a passo, como está feito, testes ao vivo, fechamento e perguntas prováveis.
- [x] Corrigir frases que o login tornou falsas (conexão com o banco antes do roteador).
