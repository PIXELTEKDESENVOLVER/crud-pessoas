<?php

declare(strict_types=1);

namespace App\Tempo;

use DateTimeImmutable;

/** Relógio parado num momento: usado nos testes e na API de teste. */
final class RelogioFixo implements Relogio
{
    public function __construct(private readonly DateTimeImmutable $momento)
    {
    }

    public function agora(): DateTimeImmutable
    {
        return $this->momento;
    }
}
