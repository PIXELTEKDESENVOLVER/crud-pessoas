<?php

declare(strict_types=1);

use App\Domain\Usuario;
use App\Exception\HttpException;
use App\Exception\ValidationException;
use App\Repository\PdoAutenticacaoRepository;
use App\Service\AutenticacaoService;

/** O que um erro virou: "401 codigo", "422 campo,campo" ou o tipo recebido. */
function erroDeAutenticacao(callable $acao): string
{
    $erro = capturar($acao);

    return match (true) {
        $erro instanceof HttpException => $erro->status() . ' ' . $erro->errorCode(),
        $erro instanceof ValidationException => '422 ' . implode(',', array_keys($erro->fields())),
        default => get_debug_type($erro),
    };
}

/**
 * O login com o relógio parado em 07/12/2026 10:00 de São Paulo (13:00Z) e um
 * gerador de token fixo. A sessão dura 8 h: vale até 21:00Z, exclusive.
 */
function testeAutenticacao(): int
{
    $casos = 0;
    $pdo = bancoEmMemoria();
    $repo = new PdoAutenticacaoRepository($pdo, relogioDeTeste());
    $repo->criarUsuario(new Usuario(null, 'Recepção', 'recepcao@clinica.local', password_hash('recepcao123', PASSWORD_DEFAULT)));
    $servico = static fn (string $agora): AutenticacaoService
        => new AutenticacaoService($repo, relogioAs($agora), static fn (): string => 'tok-1');
    $as10 = $servico('2026-12-07 10:00');

    $sessao = $as10->entrar(['email' => 'recepcao@clinica.local', 'senha' => 'recepcao123']);
    afirmarIgual(
        ['tok-1', '2026-12-07T21:00:00Z', 'recepcao@clinica.local'],
        [$sessao->token, $sessao->expiraEm, $sessao->usuario->email()],
        'login certo: token, expira em 8 h (UTC) e o usuário',
    );
    $guardados = $pdo->query('SELECT token_hash FROM sessoes')->fetchAll(PDO::FETCH_COLUMN);
    afirmarIgual([hash('sha256', 'tok-1')], $guardados, 'o banco guarda só o hash SHA-256 do token');
    $casos += 2;

    // Os próximos logins precisam de tokens novos (o hash é único no banco).
    $contador = 0;
    $outro = new AutenticacaoService($repo, relogioAs('2026-12-07 10:00'), static function () use (&$contador): string {
        return 'tok-x' . ++$contador;
    });
    $comEspacos = $outro->entrar(['email' => '  Recepcao@Clinica.LOCAL ', 'senha' => 'recepcao123']);
    afirmarIgual('Recepção', $comEspacos->usuario->nome(), 'e-mail com espaços e maiúsculas também entra');
    $casos++;
    afirmarIgual('401 credenciais_invalidas', erroDeAutenticacao(static fn () => $outro->entrar(['email' => 'recepcao@clinica.local', 'senha' => 'errada'])), 'senha errada: 401');
    afirmarIgual('401 credenciais_invalidas', erroDeAutenticacao(static fn () => $outro->entrar(['email' => 'ninguem@clinica.local', 'senha' => 'recepcao123'])), 'e-mail desconhecido: o mesmo 401');
    // Revisão final: o hash de espera é fixo. Antes, password_hash(random_bytes(16)) lançava
    // ValueError (byte NUL) em ~6% dos e-mails desconhecidos e ainda deixava esse caminho mais lento.
    afirmarIgual('bcrypt', password_get_info(AutenticacaoService::HASH_DE_ESPERA)['algoName'], 'o hash de espera é um bcrypt pronto');
    afirmarIgual(PASSWORD_DEFAULT === PASSWORD_BCRYPT, !password_needs_rehash(AutenticacaoService::HASH_DE_ESPERA, PASSWORD_DEFAULT), 'com o mesmo custo do password_hash padrão');
    $casos += 2;
    afirmarIgual('422 email,senha', erroDeAutenticacao(static fn () => $outro->entrar([])), 'corpo vazio: 422 nos dois campos');
    afirmarIgual('422 senha', erroDeAutenticacao(static fn () => $outro->entrar(['email' => 'a@b', 'senha' => ['x']])), 'senha que não é texto: 422');
    $casos += 4;

    afirmarIgual('recepcao@clinica.local', $servico('2026-12-07 17:59:59')->usuarioDoToken('tok-1')->email(), 'token vale 1 s antes de vencer');
    afirmarIgual('401 nao_autenticado', erroDeAutenticacao(static fn () => $servico('2026-12-07 18:00')->usuarioDoToken('tok-1')), 'no instante de vencer: 401');
    $casos += 2;

    foreach ([null, '', 'outro'] as $token) {
        afirmarIgual('401 nao_autenticado', erroDeAutenticacao(static fn () => $as10->usuarioDoToken($token)), 'token ' . var_export($token, true) . ': 401');
        $casos++;
    }

    $as10->sair('tok-1');
    afirmarIgual('401 nao_autenticado', erroDeAutenticacao(static fn () => $as10->usuarioDoToken('tok-1')), 'depois de sair, o token não vale mais');
    $casos++;

    $real = new AutenticacaoService($repo, relogioDeTeste());
    afirmar('o gerador padrão dá 64 caracteres hexadecimais', preg_match('/^[0-9a-f]{64}$/', $real->entrar(['email' => 'recepcao@clinica.local', 'senha' => 'recepcao123'])->token) === 1);
    $casos++;

    return $casos;
}

/** O token sai do cabeçalho Authorization: Bearer; o Apache, depois do rewrite, o entrega como REDIRECT_HTTP_AUTHORIZATION. */
function testeBearer(): int
{
    $comCabecalho = static function (string $chave, string $valor): ?string {
        $_SERVER[$chave] = $valor;
        $token = pedidoDeTeste('GET', '/pacientes')->bearer();
        unset($_SERVER[$chave]);

        return $token;
    };

    $casos = [
        [$comCabecalho('HTTP_AUTHORIZATION', 'Bearer abc123'), 'abc123', 'Bearer abc123'],
        [$comCabecalho('HTTP_AUTHORIZATION', 'bearer   abc123  '), 'abc123', 'sem diferenciar maiúsculas e com espaços'],
        [$comCabecalho('HTTP_AUTHORIZATION', 'Basic dXNlcjpzZW5oYQ=='), null, 'outro esquema não é token'],
        [$comCabecalho('HTTP_AUTHORIZATION', 'Bearer '), null, 'Bearer vazio não é token'],
        [$comCabecalho('REDIRECT_HTTP_AUTHORIZATION', 'Bearer xyz'), 'xyz', 'o cabeçalho que o Apache repassa no rewrite'],
        [pedidoDeTeste('GET', '/pacientes')->bearer(), null, 'sem cabeçalho: null'],
    ];

    foreach ($casos as [$recebido, $esperado, $descricao]) {
        afirmarIgual($esperado, $recebido, $descricao);
    }

    unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['CONTENT_TYPE']);

    return count($casos);
}
