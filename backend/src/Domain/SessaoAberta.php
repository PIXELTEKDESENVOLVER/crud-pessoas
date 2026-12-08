<?php

declare(strict_types=1);

namespace App\Domain;

/** O resultado de um login: o token (só o navegador fica com ele), até quando vale e quem entrou. */
final class SessaoAberta
{
    public function __construct(
        public readonly string $token,
        public readonly string $expiraEm,
        public readonly Usuario $usuario,
    ) {
    }
}
