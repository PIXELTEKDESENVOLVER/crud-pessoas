<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Médico da clínica. O CRM é o par (número, UF): o mesmo número pode existir
 * em outro estado. Inativo não recebe consulta nova, mas mantém o histórico.
 */
final class Medico
{
    public function __construct(
        private readonly ?int $id,
        private readonly string $nome,
        private readonly string $crmNumero,
        private readonly string $crmUf,
        private readonly string $especialidade,
        private readonly bool $ativo,
        private readonly ?string $criadoEm = null,
    ) {
    }

    public function comId(int $id): self
    {
        return new self($id, $this->nome, $this->crmNumero, $this->crmUf, $this->especialidade, $this->ativo, $this->criadoEm);
    }

    public function comCriadoEm(string $criadoEm): self
    {
        return new self($this->id, $this->nome, $this->crmNumero, $this->crmUf, $this->especialidade, $this->ativo, $criadoEm);
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function nome(): string
    {
        return $this->nome;
    }

    public function crmNumero(): string
    {
        return $this->crmNumero;
    }

    public function crmUf(): string
    {
        return $this->crmUf;
    }

    public function especialidade(): string
    {
        return $this->especialidade;
    }

    public function ativo(): bool
    {
        return $this->ativo;
    }

    public function criadoEm(): ?string
    {
        return $this->criadoEm;
    }
}
