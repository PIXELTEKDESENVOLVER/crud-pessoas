<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Entidade de domínio: não conhece HTTP nem banco de dados.
 */
final class Paciente
{
    public function __construct(
        private readonly ?int $id,
        private readonly string $nome,
        private readonly Cpf $cpf,
        private readonly string $rg,
        private readonly string $nomeGenitora,
        private readonly ?string $criadoEm = null,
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

    public function cpf(): Cpf
    {
        return $this->cpf;
    }

    public function rg(): string
    {
        return $this->rg;
    }

    public function nomeGenitora(): string
    {
        return $this->nomeGenitora;
    }

    /**
     * Data e hora do cadastro (ISO 8601, UTC), preenchida pela persistência.
     * Nula enquanto o paciente ainda não foi gravado.
     */
    public function criadoEm(): ?string
    {
        return $this->criadoEm;
    }

    /**
     * Devolve uma cópia com o identificador atribuído pela persistência.
     * Mantém a entidade imutável, sem expor setter.
     */
    public function comId(int $id): self
    {
        return new self($id, $this->nome, $this->cpf, $this->rg, $this->nomeGenitora, $this->criadoEm);
    }
}
