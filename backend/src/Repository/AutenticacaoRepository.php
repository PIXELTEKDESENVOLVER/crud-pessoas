<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Usuario;

/**
 * Usuários e sessões. O token nunca chega aqui: só o hash SHA-256 dele.
 * Datas em UTC ISO (`Y-m-d\TH:i:s\Z`), que ordenam como texto.
 */
interface AutenticacaoRepository
{
    public function criarUsuario(Usuario $usuario): Usuario;

    public function buscarPorEmail(string $email): ?Usuario;

    public function contarUsuarios(): int;

    public function criarSessao(int $usuarioId, string $tokenHash, string $expiraEm): void;

    /** O dono da sessão, se ela existe e ainda vale (expira_em > agora). */
    public function usuarioDaSessao(string $tokenHash, string $agoraUtc): ?Usuario;

    public function removerSessao(string $tokenHash): void;
}
