# Etapa 6: Login (base, perfil recepção) — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Só quem fez login usa a API e o site: `POST /login` devolve um token, todas as rotas menos `/health` e `/login` exigem `Authorization: Bearer …`, e o site manda para `login.html` quem não tem token.

**Architecture:** Tabelas `usuarios` e `sessoes` (hash SHA-256 do token, `expira_em` em 8 h, UTC ISO). Um `AutenticacaoRepository` (PDO, contrato no SQLite e no MySQL) e um `AutenticacaoService` com o `Relogio` e o gerador de token injetados. O `Bootstrap` barra a requisição antes do roteador. No front, o token fica em `sessionStorage`; o cliente HTTP manda o cabeçalho e, num 401, leva para o login.

**Tech Stack:** PHP 8.3 sem framework (`password_hash`/`password_verify`, `random_bytes`, `hash('sha256')`), PDO SQLite/MySQL, JS ES Modules sem dependências.

**Spec:** `docs/superpowers/specs/2026-12-07-clinica-design.md` (5.5 Login, base; 6, linha 6). O perfil `medico` é bônus e **fica fora** desta etapa.

**Aprovação:** o usuário pediu, depois da Etapa 5, que o trabalho siga até o fim sem pausas ("Agora você só para quando você terminar tudo"): plano, execução, merge e push sem perguntar a cada etapa.

## Global Constraints

- Tabela `usuarios`: email único, `senha_hash` (`password_hash`) e nome. Tabela `sessoes`: hash SHA-256 do token, `usuario_id` e `expira_em` (8 h).
- `POST /login` devolve um token aleatório (`random_bytes`). O front guarda em `sessionStorage` e envia `Authorization: Bearer …` (sem cookie e sem `Allow-Credentials`).
- `POST /logout` apaga a sessão.
- Todas as rotas exceto `/health` e `/login` exigem token (`401`). Sem token, o site manda para `login.html`.
- `Cors.php` libera `Authorization` em `Allow-Headers`.
- O seed cria `recepcao@clinica.local`, com a senha didática documentada no README.
- Os testes HTTP fazem login antes.
- README cita as limitações: sem limpeza de sessões expiradas e sem limite de tentativas no `/login`.
- Datas geradas no PHP pelo `Relogio`; SQL só no repositório; front sem `innerHTML`; commits com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Decisões deste plano

- Senha didática do seed: `recepcao123`. A suíte HTTP cria o próprio usuário (`suite@clinica.local`) no banco temporário, antes de subir a API.
- Erros: `401 nao_autenticado` ("Faça login para continuar.") sem token, token desconhecido ou vencido; `401 credenciais_invalidas` ("E-mail ou senha incorretos.") no login errado; `422` com `fields.email`/`fields.senha` quando faltam.
- `POST /login` → `200 {"data": {"token", "expira_em", "usuario": {"id","nome","email"}}}`; `POST /logout` → `204`.
- O e-mail é comparado sem espaços e em minúsculas. Com e-mail desconhecido o serviço ainda roda um `password_verify` contra um hash fixo, para o tempo de resposta não revelar quais e-mails existem.
- `expira_em` é `RelogioDoSistema::carimboUtc(agora + 8 h)`; "vencida" = `expira_em <= agora` comparando os textos ISO UTC (ordenam como datas).
- O Apache não repassa `Authorization` ao PHP por padrão: o `.htaccess` copia para `HTTP_AUTHORIZATION`, e o `Request` lê também `REDIRECT_HTTP_AUTHORIZATION`. O smoke prova isso no Apache de verdade.
- O seed do usuário fica numa classe própria, `SemeadorDeUsuarios`, para não mexer na assinatura do `Semeador`.

## Review Focus

1. **Sessão vencida:** com o relógio 1 s depois de `expira_em`, o token vira `401`; 1 s antes ainda vale. (Task 2)
2. **Token só existe em hash no banco:** o banco guarda `hash('sha256', token)`, nunca o token; outro token com o mesmo prefixo não entra. (Tasks 1 e 2)
3. **Logout de verdade:** depois do `POST /logout`, o mesmo token dá `401` em qualquer rota. (Task 3)
4. **Preflight com `Authorization`:** o `OPTIONS` não exige token e libera `Authorization`; sem isso o navegador nem chega a mandar o `GET`. (Task 3)
5. **401 no front:** qualquer `401` fora do `/login` apaga o token e leva para `login.html`; o `401` do próprio login vira mensagem na tela, sem redirecionar. (Task 4)

---

### Task 1: Tabelas, repositório de autenticação, contrato e seed do usuário

**Files:**
- Modify: `backend/database/schema.sqlite.sql`, `backend/database/schema.mysql.sql` (tabelas `usuarios` e `sessoes`, `sessoes.usuario_id` com FK `ON DELETE CASCADE`, `UNIQUE` em `usuarios.email` e em `sessoes.token_hash`)
- Create: `backend/src/Domain/Usuario.php`, `backend/src/Repository/AutenticacaoRepository.php`, `backend/src/Repository/PdoAutenticacaoRepository.php`, `backend/src/Database/SemeadorDeUsuarios.php`, `backend/tests/contratoAutenticacao.php`
- Modify: `backend/bin/seed.php`, `backend/tests/unidade.php`, `backend/tests/unidadeMysql.php` (DROP de `sessoes` e `usuarios` em `recriarTabelas`), `backend/tests/grupos/semeador.php`, `backend/tests/grupos/esquema.php` (se contar tabelas)

**Interfaces:**
- Produces:
  - `final class Usuario { __construct(?int $id, string $nome, string $email, string $senhaHash); id(): ?int; nome(): string; email(): string; senhaHash(): string }`
  - `interface AutenticacaoRepository { criarUsuario(Usuario $u): Usuario; buscarPorEmail(string $email): ?Usuario; contarUsuarios(): int; criarSessao(int $usuarioId, string $tokenHash, string $expiraEm): void; usuarioDaSessao(string $tokenHash, string $agoraUtc): ?Usuario; removerSessao(string $tokenHash): void }` — `usuarioDaSessao` só devolve quando `expira_em > :agora`.
  - `PdoAutenticacaoRepository(PDO $pdo, Relogio $relogio)` (o relógio carimba `criado_em`).
  - `SemeadorDeUsuarios(AutenticacaoRepository)` com `public const EMAIL = 'recepcao@clinica.local'`, `SENHA = 'recepcao123'`, `NOME = 'Recepção'` e `semear(): int` (1 se criou, 0 se já havia usuário).

- [ ] **Step 1: Failing contract** `contratoAutenticacao(AutenticacaoRepository $repo, string $onde): int`: vazio → `contarUsuarios()` 0 e `buscarPorEmail('x@y')` null; `criarUsuario` devolve id e o mesmo e-mail/nome/hash; `buscarPorEmail` acha; e-mail repetido → `PDOException` 23000; `criarSessao(id, hash('sha256','abc'), '2026-12-07T21:00:00Z')`; `usuarioDaSessao(hash('sha256','abc'), '2026-12-07T20:59:59Z')` acha o usuário; com `'2026-12-07T21:00:00Z'` → null (vencida); `usuarioDaSessao(hash('sha256','abd'), …)` → null; `removerSessao` → depois null.
- [ ] **Step 2:** `semeador.php`: `SemeadorDeUsuarios` cria 1 usuário com `password_verify('recepcao123', hash)` verdadeiro; rodar de novo cria 0.
- [ ] **Step 3: Run** `docker compose --profile testes run --rm unidade` → FAIL (classe inexistente).
- [ ] **Step 4: Implement** schemas, classes e `seed.php` (imprime também "1 usuário" quando cria).
- [ ] **Step 5: Run** `unidade` → PASS; `docker compose --profile testes run --build --rm unidade-mysql` → PASS.
- [ ] **Step 6: Commit** `Login: tabelas usuarios e sessoes, repositório, contrato e usuário do seed`.

### Task 2: AutenticacaoService

**Files:**
- Create: `backend/src/Service/AutenticacaoService.php`, `backend/src/Domain/SessaoAberta.php`, `backend/tests/grupos/autenticacao.php`
- Modify: `backend/tests/unidade.php`

**Interfaces:**
- Consumes: `AutenticacaoRepository` (Task 1), `Relogio`.
- Produces:
  - `final class SessaoAberta { public readonly string $token; public readonly string $expiraEm; public readonly Usuario $usuario; }`
  - `AutenticacaoService::__construct(AutenticacaoRepository $repo, Relogio $relogio, ?Closure $gerarToken = null)` (padrão: `bin2hex(random_bytes(32))`)
  - `entrar(array $dados): SessaoAberta` — 422 `ValidationException` (`email`: "Informe o e-mail.", `senha`: "Informe a senha."), 401 `HttpException('credenciais_invalidas', 'E-mail ou senha incorretos.')`.
  - `usuarioDoToken(?string $token): Usuario` — 401 `HttpException('nao_autenticado', 'Faça login para continuar.')` para null, vazio, desconhecido ou vencido.
  - `sair(string $token): void`.
  - `public const DURACAO = '+8 hours'`.

- [ ] **Step 1: Failing tests** com `RelogioFixo` 2026-12-07 10:00 (São Paulo = 13:00Z) e gerador fixo `'tok-1'`: login certo devolve `token 'tok-1'`, `expiraEm '2026-12-07T21:00:00Z'`, usuário; o repositório guardou `hash('sha256','tok-1')` (nunca `'tok-1'`); e-mail com espaços e maiúsculas entra; senha errada e e-mail desconhecido → 401 `credenciais_invalidas`; corpo vazio → 422 com os dois campos; `usuarioDoToken('tok-1')` às 17:59:59 (20:59:59Z) acha, às 18:00:00 → 401; `null`, `''` e `'outro'` → 401 `nao_autenticado`; `sair('tok-1')` e depois `usuarioDoToken` → 401.
- [ ] **Step 2: Run** `unidade` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `unidade` → PASS.
- [ ] **Step 5: Commit** `Login: serviço de autenticação com sessão de 8 h`.

### Task 3: HTTP — /login, /logout, a barreira de 401, CORS e a suíte logada

**Files:**
- Create: `backend/src/Controller/AutenticacaoController.php`, `backend/tests/casos/autenticacao.php`
- Modify: `backend/src/Http/Request.php` (`bearer(): ?string`; `REDIRECT_HTTP_AUTHORIZATION`), `backend/public/.htaccess`, `backend/src/Bootstrap.php` (barreira antes do roteador), `backend/src/Routes.php` (6º parâmetro `callable $autenticacao`: `POST /login`, `POST /logout`), `backend/src/Http/Cors.php` (`Content-Type, Authorization`), `backend/tests/grupos/rotas.php`, `backend/tests/grupos/erros.php` ou `protocolo`, `backend/tests/rodarIsolado.php` (cria `suite@clinica.local`), `backend/tests/rodar.php` (login antes; `define('TOKEN', …)`), `backend/tests/apoioHttp.php` (`api()` manda `Authorization` quando há token), `backend/tests/casos/protocolo.php` (preflight com `Authorization`), `scripts/smoke-test.sh` (login com a senha do seed; `curl` com o cabeçalho)

**Interfaces:**
- Consumes: `AutenticacaoService` (Task 2).
- Produces: `POST /login`, `POST /logout`; `Request::bearer()`; `Routes::register(..., callable $painel, callable $autenticacao)`.

- [ ] **Step 1: Failing tests:**
  - `rotas.php`: `POST /login` e `POST /logout` chamam a fábrica de autenticação; `GET /login` → 405 `Allow: POST`.
  - `Request::bearer()`: `Bearer abc` → `'abc'`; `bearer  abc ` → `'abc'`; `Basic x` → null; sem cabeçalho → null; `REDIRECT_HTTP_AUTHORIZATION` também vale.
  - `casos/autenticacao.php` (`testeAutenticacao`): sem token `GET /pacientes` → 401 `nao_autenticado`; `GET /health` sem token → 200; `POST /login` senha errada → 401 `credenciais_invalidas`; `{}` → 422 com `email` e `senha`; login certo → 200 com token de 64 hex, `expira_em` `2026-12-07T21:00:00Z` e `usuario.email`; com esse token `GET /painel` → 200; `POST /logout` → 204; depois `GET /pacientes` com o mesmo token → 401; token inventado → 401; `OPTIONS /pacientes` sem token com `Access-Control-Request-Headers: authorization` → 204 e `Access-Control-Allow-Headers` contendo `Authorization`.
- [ ] **Step 2: Run** `unidade` e `testes` → FAIL.
- [ ] **Step 3: Implement** (a barreira deixa passar `OPTIONS`, `/health` e `/login`; o resto chama `usuarioDoToken($request->bearer())`).
- [ ] **Step 4: Run** `unidade`, `testes` → PASS; `docker compose up -d --build` e o smoke → PASS (prova o `Authorization` passando pelo Apache).
- [ ] **Step 5: Commit** `Login: /login, /logout, 401 nas rotas, CORS com Authorization e suíte HTTP logada`.

### Task 4: Front — sessão, cliente HTTP com token e menu com "Sair"

**Files:**
- Create: `frontend/public/js/sessao.js`, `frontend/tests/grupos/sessao.js`
- Modify: `frontend/public/js/api.js` (`criarRequisicao({ baseUrl, fetchImpl, lerToken, aoNaoAutenticado })`; `criarAutenticacaoApi` / `autenticacaoApi` com `entrar(email, senha)` e `sair()`), `frontend/public/js/ui/menu.js` (`montarMenu(documento, container, caminho, usuario = null, aoSair = null)`), `frontend/tests/grupos/api.js`, `frontend/tests/grupos/menu.js`, `frontend/tests/rodar.js`

**Interfaces:**
- Produces:
  - `criarSessao(armazenamento)` → `{ guardar({ token, usuario }), token(): string|null, usuario(): {nome,email}|null, apagar() }`; `sessao` padrão sobre `globalThis.sessionStorage` (ausente no Node → memória).
  - Cliente HTTP: com token, manda `Authorization: Bearer <token>`; `401` em qualquer caminho que não seja `/login` chama `aoNaoAutenticado()` (padrão: `sessao.apagar()` e `location.assign('login.html')`) e lança o `ApiError` mesmo assim.
  - `autenticacaoApi.entrar(email, senha)` → `data` de `POST /login`; `sair()` → `POST /logout`.
  - Menu: com `usuario`, acrescenta um rodapé com o nome e um botão "Sair" que chama `aoSair`.

- [ ] **Step 1: Failing tests:** sessão guarda, lê, apaga e devolve null com JSON quebrado no armazenamento; a requisição leva `Authorization: Bearer t1` quando `lerToken()` dá `'t1'` e não leva quando dá null; `401` em `/pacientes` chama `aoNaoAutenticado` uma vez; `401` em `/login` não chama; `entrar` faz `POST /login` com `{email, senha}`; menu com usuário mostra o nome e o botão "Sair", e o clique chama `aoSair`; sem usuário não há botão.
- [ ] **Step 2: Run** `frontend-testes` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `frontend-testes` → PASS.
- [ ] **Step 5: Commit** `Front: sessão, token nas requisições, 401 leva ao login e menu com Sair`.

### Task 5: Front — página de login, guarda das páginas, README e conferência

**Files:**
- Create: `frontend/public/login.html`, `frontend/public/js/paginas/login.js`
- Modify: `frontend/public/js/paginas/comum.js` (sem token → `login.html`; menu com usuário e "Sair" que chama `autenticacaoApi.sair()`, apaga a sessão e vai para o login), `frontend/public/css/style.css` (tela de login e rodapé do menu), `README.md`

- [ ] **Step 1:** `login.html` com `label` nos campos, `aria-live` na mensagem, sem menu; `paginas/login.js`: valida vazio no navegador, chama `entrar`, guarda a sessão e vai para `index.html`; erro mostra a mensagem da API (e os campos do 422).
- [ ] **Step 2:** todas as suítes (`unidade`, `testes`, `unidade-mysql --build`, `frontend-testes`); `docker compose up -d --build`; smoke.
- [ ] **Step 3: Navegador (uma vez, sem digitar senha):** abrir `index.html` sem sessão → vai para `login.html`; a tela de login aparece certa em 375 px; com uma sessão de teste criada pela API (token obtido pelo smoke/curl e posto no `sessionStorage` pelo console) o painel abre, o menu mostra "Recepção" e "Sair", e "Sair" volta ao login e invalida o token.
- [ ] **Step 4:** README: funcionalidade, rotas `/login` e `/logout`, como entrar (e-mail e senha do seed), 401, CORS com `Authorization`, `.htaccess`, limitações (sem limpeza de sessões expiradas, sem limite de tentativas), contagens das suítes, smoke, checklist.
- [ ] **Step 5: Commit** `Front: página de login e páginas protegidas; README da Etapa 6`.
