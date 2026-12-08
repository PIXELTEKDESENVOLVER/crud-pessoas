<?php

declare(strict_types=1);

namespace App\Domain;

/** Quem entra no sistema (Etapa 6: só a recepção). A senha só existe como hash. */
final class Usuario
{
    public function __construct(
        private readonly ?int $id,
        private readonly string $nome,
        private readonly string $email,
        private readonly string $senhaHash,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function nome(): string
    {
        return $this->nome;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function senhaHash(): string
    {
        return $this->senhaHash;
    }
}
