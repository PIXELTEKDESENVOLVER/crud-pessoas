<?php

declare(strict_types=1);

namespace App\Domain;

/** Uma consulta: quem, com quem, quando e em que status. */
final class Consulta
{
    public function __construct(
        private readonly ?int $id,
        private readonly int $pacienteId,
        private readonly int $medicoId,
        private readonly Horario $dataHora,
        private readonly string $status,
        private readonly string $observacao = '',
        private readonly ?string $criadoEm = null,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function pacienteId(): int
    {
        return $this->pacienteId;
    }

    public function medicoId(): int
    {
        return $this->medicoId;
    }

    public function dataHora(): Horario
    {
        return $this->dataHora;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function observacao(): string
    {
        return $this->observacao;
    }

    public function criadoEm(): ?string
    {
        return $this->criadoEm;
    }

    public function comId(int $id): self
    {
        return new self($id, $this->pacienteId, $this->medicoId, $this->dataHora, $this->status, $this->observacao, $this->criadoEm);
    }
}
