<?php

declare(strict_types=1);

namespace App\Database;

use App\Domain\Usuario;
use App\Repository\AutenticacaoRepository;

/**
 * O usuário da recepção, para dar para entrar logo depois do `docker compose
 * up`. Senha didática, documentada no README: projeto de estudo, nunca use
 * esta senha num sistema de verdade.
 */
final class SemeadorDeUsuarios
{
    public const EMAIL = 'recepcao@clinica.local';
    public const SENHA = 'recepcao123';
    public const NOME = 'Recepção';

    public function __construct(private readonly AutenticacaoRepository $repositorio)
    {
    }

    /** @return int quantos usuários criou (0 se já havia algum) */
    public function semear(): int
    {
        if ($this->repositorio->contarUsuarios() > 0) {
            return 0;
        }

        $this->repositorio->criarUsuario(new Usuario(null, self::NOME, self::EMAIL, password_hash(self::SENHA, PASSWORD_DEFAULT)));

        return 1;
    }
}
