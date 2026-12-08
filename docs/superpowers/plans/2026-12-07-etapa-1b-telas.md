# Etapa 1b — Base: telas — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trocar a página única por quatro páginas (Painel, Agenda, Pacientes, Médicos) com um menu lateral comum, mantendo o CRUD atual funcionando na página Pacientes.

**Architecture:** Uma página HTML por tela; cada uma carrega `js/paginas/<pagina>.js`. O menu é gerado por `js/ui/menu.js` a partir de uma lista pura em `js/navegacao.js`. A lógica pura (qual página está ativa, quais itens) é testada no Node; o DOM do menu é testado com um documento falso mínimo, porque a suíte do front roda sem navegador.

**Tech Stack:** HTML, CSS, JavaScript ES modules sem dependências; testes com `frontend/tests/rodar.js` (Node 22 no container `frontend-testes`, ou o navegador local, já que não há Node no Windows).

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (seções 4, 5.4 e a linha 1b da seção 6).

## Global Constraints

- Sem framework e sem dependências; `frontend/package.json` continua sem `dependencies`.
- Menu gerado com `createElement`, **sem `innerHTML`**, com a página atual marcada.
- Em tela estreita o menu vira barra superior.
- Mantém o tema escuro atual e as variáveis CSS de `css/style.css`.
- Páginas: `index.html` (Painel), `agenda.html`, `pacientes.html`, `medicos.html`. `login.html` fica para a etapa 6.
- Páginas ainda vazias (Agenda, Médicos) mostram "em construção".
- Nada muda no backend nem na API. O renome Pessoa → Paciente no código é da etapa 2a; nesta etapa mudam só os títulos visíveis das páginas.
- Etapa pronta = suítes verdes, conferência no navegador, README atualizado, commit.

## Review Focus

1. Caminho servido com barra final ou na raiz (`/`, `/index.html`, `/pasta/`) — o Painel deve aparecer marcado. Teste em Task 1.
2. Caminho desconhecido (`/qualquer.html`) — nenhum item marcado, sem erro. Teste em Task 1.
3. Página aberta por `127.0.0.1` ou com `?x=1` / `#ancora` — a marcação usa só o nome do arquivo. Teste em Task 1.
4. Nome de página com caracteres especiais no texto do menu — o texto entra por `textContent`, nunca como HTML. Teste em Task 2.
5. Tela de celular (375 px) — menu vira barra no topo e a tabela de pacientes continua rolando na horizontal. Conferência no navegador em Task 4.

---

### Task 1: Lista de páginas e página atual (módulo puro)

**Files:**
- Create: `frontend/public/js/navegacao.js`
- Create: `frontend/tests/grupos/navegacao.js`
- Modify: `frontend/tests/rodar.js` (registrar `['navegação', testeNavegacao]`)

**Interfaces:**
- Produces:
  - `export const PAGINAS` — array congelado, nesta ordem:
    `{ id: 'painel', rotulo: 'Painel', href: 'index.html' }`,
    `{ id: 'agenda', rotulo: 'Agenda', href: 'agenda.html' }`,
    `{ id: 'pacientes', rotulo: 'Pacientes', href: 'pacientes.html' }`,
    `{ id: 'medicos', rotulo: 'Médicos', href: 'medicos.html' }`.
  - `export function paginaAtual(caminho: string): string | null` — id da página do `pathname`.
  - `export function itensDoMenu(caminho: string): Array<{id, rotulo, href, atual: boolean}>`.

- [ ] **Step 1: Write the failing test** `testeNavegacao()` em `tests/grupos/navegacao.js`, devolvendo o número de casos:
  - `paginaAtual('/')` → `'painel'`; `paginaAtual('/index.html')` → `'painel'`; `paginaAtual('/pasta/')` → `'painel'`.
  - `paginaAtual('/agenda.html')` → `'agenda'`; `paginaAtual('/pasta/medicos.html')` → `'medicos'`.
  - `paginaAtual('/qualquer.html')` → `null`.
  - `paginaAtual('/pacientes.html?x=1#topo')` → `'pacientes'` (o chamador pode passar `location.pathname`, mas a função não pode quebrar com sufixos).
  - `paginaAtual('/PACIENTES.HTML')` → `'pacientes'`.
  - `itensDoMenu('/agenda.html').map(i => i.atual)` → `[false, true, false, false]`.
  - `itensDoMenu('/qualquer.html').every(i => !i.atual)` → `true`.
  - `itensDoMenu('/').map(i => i.rotulo)` → `['Painel', 'Agenda', 'Pacientes', 'Médicos']`.
  - `Object.isFrozen(PAGINAS)` → `true`.

- [ ] **Step 2: Run to see it fail**
  Run: `docker compose --profile testes run --rm frontend-testes`
  Expected: `FALHA navegação` (módulo não existe).

- [ ] **Step 3: Implement** `navegacao.js`: corta `?` e `#`, pega o último segmento após `/`, minúsculas; vazio vira `index.html`; procura em `PAGINAS` por `href`.

- [ ] **Step 4: Run to see it pass** — mesmo comando, `0 falha(s)`.

- [ ] **Step 5: Commit** — `git add frontend/public/js/navegacao.js frontend/tests` · `"Front: lista de páginas e página atual"`.

### Task 2: Menu lateral no DOM

**Files:**
- Create: `frontend/public/js/ui/menu.js`
- Create: `frontend/tests/apoio/domFalso.js`
- Create: `frontend/tests/grupos/menu.js`
- Modify: `frontend/tests/rodar.js` (registrar `['menu', testeMenu]`)

**Interfaces:**
- Consumes: `itensDoMenu(caminho)` (Task 1).
- Produces: `export function montarMenu(documento: Document, container: Element, caminho: string): void` — esvazia `container` e põe dentro:
  - um `<a class="menu-marca" href="index.html">` com o texto `Clínica`;
  - um `<nav aria-label="Menu principal">` com um `<ul class="menu-lista">` e um `<li>` por item, cada um com `<a class="menu-link" href="...">rótulo</a>`;
  - no item atual: classe extra `menu-link--atual` e `aria-current="page"`.
- `domFalso.js`: `export function criarDocumentoFalso()` devolvendo um objeto com `createElement(tag)`; cada elemento falso tem `tagName`, `children`, `textContent`, `className`, `attributes` (objeto), `setAttribute`, `getAttribute`, `appendChild`, `replaceChildren(...filhos)` e um setter `innerHTML` que **lança erro** (para provar que o menu não o usa). Só o necessário para estes testes.

- [ ] **Step 1: Write the failing test** `testeMenu()`:
  - Com `montarMenu(doc, container, '/pacientes.html')`: o container tem 2 filhos (marca e `nav`); o `nav` tem `aria-label` `'Menu principal'`; a lista tem 4 `li`; os `href` são `['index.html','agenda.html','pacientes.html','medicos.html']`.
  - Só o link de Pacientes tem `aria-current === 'page'` e `className` contendo `menu-link--atual`; os outros não têm `aria-current`.
  - Chamar `montarMenu` duas vezes no mesmo container deixa 2 filhos (não duplica).
  - O texto dos links vem por `textContent` (`'Médicos'` intacto) e nenhum setter de `innerHTML` é chamado (o documento falso lança se for).

- [ ] **Step 2: Run to see it fail** — `FALHA menu`.

- [ ] **Step 3: Implement** `ui/menu.js` com `documento.createElement`, `textContent`, `setAttribute` e `container.replaceChildren(...)`.

- [ ] **Step 4: Run to see it pass.**

- [ ] **Step 5: Commit** — `"Front: menu lateral montado sem innerHTML"`.

### Task 3: Layout com menu e as quatro páginas

**Files:**
- Create: `frontend/public/js/paginas/comum.js`
- Create: `frontend/public/agenda.html`, `frontend/public/medicos.html`, `frontend/public/pacientes.html`
- Create: `frontend/public/js/paginas/agenda.js`, `frontend/public/js/paginas/medicos.js`
- Modify: `frontend/public/css/style.css`
- Modify: `scripts/smoke-test.sh`

**Interfaces:**
- Consumes: `montarMenu` (Task 2).
- Produces: `export function iniciarPagina(): void` em `paginas/comum.js` = `montarMenu(document, document.getElementById('menu'), location.pathname)`. Toda página chama isso primeiro.
- Esqueleto comum a todas as páginas (as quatro usam o mesmo):
  `<body class="layout">` → `<aside id="menu" class="menu"></aside>` + `<div class="layout-conteudo">` com o `<header class="topo">` (título da página e subtítulo), `<main class="conteudo">` e o `<footer class="rodape">` atual.
  Títulos (`<title>` e `<h1>`): `Painel — Clínica` / `Painel`, `Agenda — Clínica` / `Agenda`, `Pacientes — Clínica` / `Pacientes`, `Médicos — Clínica` / `Médicos`.
- "Em construção": `<section class="cartao em-construcao">` com um `<h2>` "Em construção" e uma frase do que virá (Agenda: "Consultas do dia, por médico, com confirmação e cancelamento."; Médicos: "Cadastro de médicos com CRM e especialidade."). `agenda.js` e `medicos.js` só chamam `iniciarPagina()`.
- `pacientes.html` nesta task: esqueleto com o `<main>` vazio; o CRUD entra na Task 4.

- [ ] **Step 1: Write the failing check** — no `scripts/smoke-test.sh`, na seção do frontend, verificar HTTP 200 em `$FRONTEND_URL/agenda.html`, `/pacientes.html` e `/medicos.html`.

- [ ] **Step 2: Run to see it fail**
  Run: `docker compose up --build -d frontend` e `API_URL=http://127.0.0.1:8081 FRONTEND_URL=http://127.0.0.1:8080 bash scripts/smoke-test.sh`
  Expected: `[FALHA]` nas três páginas novas.

- [ ] **Step 3: Implement** os arquivos acima e o CSS:
  - `.layout`: grid com menu de 220 px à esquerda e conteúdo à direita, altura mínima 100vh.
  - `.menu`: fundo da superfície, borda direita, `position: sticky; top: 0; height: 100vh`.
  - `.menu-link`: bloco, padding, cor de texto secundária; `:hover`; `.menu-link--atual` com a cor primária (`--cor-primaria`) e fundo suave; foco visível (`:focus-visible`).
  - `@media (max-width: 800px)`: `.layout` vira uma coluna; `.menu` vira barra superior (`height: auto`, `position: static`), `.menu-lista` em linha com rolagem horizontal.
  - Reaproveite as variáveis existentes; nenhuma cor nova fora de `:root`.

- [ ] **Step 4: Run to see it pass** — smoke test `todas as verificações passaram`; `frontend-testes` `0 falha(s)`.

- [ ] **Step 5: Commit** — `"Front: layout com menu e páginas Agenda, Pacientes e Médicos"`.

### Task 4: Painel e Pacientes nas suas páginas

**Files:**
- Create: `frontend/public/js/paginas/painel.js`, `frontend/public/js/paginas/pacientes.js`
- Modify: `frontend/public/index.html`, `frontend/public/pacientes.html`
- Delete: `frontend/public/js/app.js`
- Modify: `frontend/public/js/ui.js` (comentário da fachada: `paginas/*.js` no lugar de `app.js`)
- Modify: `README.md`

**Interfaces:**
- Consumes: `iniciarPagina()` (Task 3); `pessoasApi`, `validarPessoa`, `ui.*` e `calcularResumo` já existentes.
- `paginas/pacientes.js`: o conteúdo atual de `app.js` **sem** as chamadas `exibirPainelCarregando` / `renderizarPainel`, começando por `iniciarPagina()`.
- `paginas/painel.js`: `iniciarPagina()`, depois `exibirPainelCarregando()`, `pessoasApi.listar()` e `renderizarPainel(pessoas)`; em erro, `renderizarPainel([])` e uma mensagem `'Não foi possível carregar o resumo.'` no `#mensagem` (via `exibirMensagem`).
- `index.html` (Painel): os três cards atuais (rótulos "Total de pacientes", "Cadastros hoje", "Último cadastro"), um `#mensagem`, e um cartão "em construção" com "Consultas de hoje e gráfico por especialidade chegam na etapa 5.".
- `pacientes.html`: o formulário e a tabela atuais (ids inalterados, para `ui/*.js` continuarem funcionando); títulos visíveis "Novo paciente" e "Pacientes cadastrados". As mensagens de `pacientes.js` ("Pessoa cadastrada…") ficam para a 2a.

- [ ] **Step 1: Write the failing check** — no smoke test, verificar que `$FRONTEND_URL/js/app.js` responde 404 (a página única saiu) e que `$FRONTEND_URL/pacientes.html` contém `form-pessoa` (`grep -q`).

- [ ] **Step 2: Run to see it fail** — `[FALHA]` nas duas verificações.

- [ ] **Step 3: Implement** os arquivos acima. README: na estrutura, as páginas e `js/paginas/`, `js/navegacao.js`, `js/ui/menu.js`, `tests/apoio/domFalso.js`; na tabela de grupos do front, `navegação` e `menu` com suas contagens; em "Melhorias", uma linha "Menu lateral e uma página por tela (Etapa 1b)".

- [ ] **Step 4: Verify**
  - `docker compose up --build -d frontend`; smoke test: `todas as verificações passaram`.
  - `docker compose --profile testes run --rm frontend-testes`: `0 falha(s)`.
  - No navegador, em `http://127.0.0.1:8080/`: o Painel mostra os 3 cards com os 6 cadastros; clicar em cada item do menu abre a página certa com ele marcado; em Pacientes, cadastrar, editar e excluir funcionam; em 375 px de largura o menu fica no topo e a tabela rola na horizontal (Review Focus 5).

- [ ] **Step 5: Commit** — `"Front: Painel e Pacientes em páginas próprias; README"`.
