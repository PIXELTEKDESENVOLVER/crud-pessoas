<?php

declare(strict_types=1);

/**
 * Login visto de fora (5.5). A suíte já entrou antes (rodar.php define TOKEN);
 * aqui os pedidos que precisam de outro token, ou de nenhum, vão direto pelo
 * requisitar(), sem o cabeçalho automático do api().
 *
 * @param array<string, mixed>|null $dados
 * @param array<string, string> $cabecalhos
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function semToken(string $metodo, string $caminho, ?array $dados = null, array $cabecalhos = []): array
{
    $corpo = $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE);

    return requisitar(URL . $caminho, $metodo, $corpo, $cabecalhos + ['Content-Type' => 'application/json']);
}

/** @param array{status: int, corpo: string, cabecalhos: array<string, string>} $resposta */
function codigoDoErro(array $resposta): string
{
    return $resposta['status'] . ' ' . (corpo($resposta)['error']['code'] ?? '');
}

function testeLoginHttp(): int
{
    $casos = 0;

    afirmarIgual('401 nao_autenticado', codigoDoErro(semToken('GET', '/pacientes')), 'sem token, /pacientes dá 401');
    afirmarIgual(200, semToken('GET', '/health')['status'], '/health não pede token');
    afirmarIgual('401 nao_autenticado', codigoDoErro(semToken('GET', '/painel', null, ['Authorization' => 'Bearer inventado'])), 'token inventado: 401');
    $casos += 3;

    afirmarIgual('401 credenciais_invalidas', codigoDoErro(semToken('POST', '/login', ['email' => EMAIL_DA_SUITE, 'senha' => 'errada'])), 'senha errada: 401');
    $vazio = semToken('POST', '/login', []);
    afirmarIgual([422, ['email', 'senha']], [$vazio['status'], array_keys(corpo($vazio)['error']['fields'] ?? [])], 'login sem campos: 422 nos dois');
    $casos += 2;

    $entrada = semToken('POST', '/login', ['email' => EMAIL_DA_SUITE, 'senha' => SENHA_DA_SUITE]);
    $sessao = corpo($entrada)['data'] ?? [];
    $token = (string) ($sessao['token'] ?? '');
    afirmarIgual(200, $entrada['status'], 'login certo: 200');
    afirmar('com um token de 64 caracteres hexadecimais', preg_match('/^[0-9a-f]{64}$/', $token) === 1, "recebi '$token'");
    afirmarIgual(['2026-12-07T21:00:00Z', EMAIL_DA_SUITE], [$sessao['expira_em'] ?? '', $sessao['usuario']['email'] ?? ''], 'que vence em 8 h (UTC) e com o usuário');
    $casos += 3;

    $comToken = ['Authorization' => "Bearer $token"];
    afirmarIgual(200, semToken('GET', '/painel', null, $comToken)['status'], 'com o token, /painel responde 200');
    afirmarIgual(204, semToken('POST', '/logout', null, $comToken)['status'], 'logout: 204');
    afirmarIgual('401 nao_autenticado', codigoDoErro(semToken('GET', '/pacientes', null, $comToken)), 'depois do logout o mesmo token dá 401');
    $casos += 3;

    $preflight = semToken('OPTIONS', '/pacientes', null, [
        'Origin' => ORIGEM,
        'Access-Control-Request-Method' => 'GET',
        'Access-Control-Request-Headers' => 'authorization',
    ]);
    afirmarIgual(204, $preflight['status'], 'preflight não pede token');
    afirmarContem('Authorization', $preflight['cabecalhos']['access-control-allow-headers'] ?? '', 'e libera o cabeçalho Authorization');
    $casos += 2;

    return $casos;
}
