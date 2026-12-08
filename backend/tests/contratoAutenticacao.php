<?php

declare(strict_types=1);

use App\Domain\Usuario;
use App\Repository\AutenticacaoRepository;

/**
 * O contrato de AutenticacaoRepository: usuários e sessões. Roda no SQLite em
 * memória (unidade.php) e no MySQL (unidadeMysql.php). O banco guarda só o
 * hash do token; "agora" chega pronto, em UTC ISO, e a sessão vale enquanto
 * expira_em > agora.
 */
function contratoAutenticacao(AutenticacaoRepository $repo, string $onde): int
{
    $casos = 0;

    afirmarIgual(0, $repo->contarUsuarios(), "[$onde] começa sem usuários");
    afirmarIgual(null, $repo->buscarPorEmail('ninguem@clinica.local'), "[$onde] e-mail desconhecido: null");
    $casos += 2;

    $hash = password_hash('segredo', PASSWORD_DEFAULT);
    $criado = $repo->criarUsuario(new Usuario(null, 'Recepção', 'recepcao@clinica.local', $hash));
    afirmar("[$onde] criar devolve id", is_int($criado->id()) && $criado->id() > 0);
    afirmarIgual(['Recepção', 'recepcao@clinica.local', $hash], [$criado->nome(), $criado->email(), $criado->senhaHash()], "[$onde] com nome, e-mail e hash");
    $achado = $repo->buscarPorEmail('recepcao@clinica.local');
    afirmarIgual($criado->id(), $achado?->id(), "[$onde] buscar por e-mail acha o usuário");
    afirmarIgual(1, $repo->contarUsuarios(), "[$onde] um usuário");
    $casos += 4;

    $repetido = capturar(static fn () => $repo->criarUsuario(new Usuario(null, 'Outra', 'recepcao@clinica.local', $hash)));
    afirmar(
        "[$onde] e-mail repetido é recusado pelo banco (23000)",
        $repetido instanceof PDOException && (string) $repetido->getCode() === '23000',
        'recebi ' . get_debug_type($repetido),
    );
    $casos++;

    $id = (int) $criado->id();
    $repo->criarSessao($id, hash('sha256', 'abc'), '2026-12-07T21:00:00Z');

    afirmarIgual($id, $repo->usuarioDaSessao(hash('sha256', 'abc'), '2026-12-07T20:59:59Z')?->id(), "[$onde] sessão vale 1 s antes de vencer");
    afirmarIgual(null, $repo->usuarioDaSessao(hash('sha256', 'abc'), '2026-12-07T21:00:00Z'), "[$onde] no instante de expira_em já venceu");
    afirmarIgual(null, $repo->usuarioDaSessao(hash('sha256', 'abd'), '2026-12-07T20:00:00Z'), "[$onde] outro token não entra");
    $casos += 3;

    $repo->removerSessao(hash('sha256', 'abc'));
    afirmarIgual(null, $repo->usuarioDaSessao(hash('sha256', 'abc'), '2026-12-07T20:00:00Z'), "[$onde] depois de remover, a sessão some");
    $casos++;

    return $casos;
}
