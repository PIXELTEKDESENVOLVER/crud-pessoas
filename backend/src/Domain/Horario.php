<?php

declare(strict_types=1);

namespace App\Domain;

use App\Tempo\RelogioDoSistema;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Início de uma consulta, no horário local da clínica.
 * Só aceita e só produz `Y-m-d H:i:00`: assim a comparação de texto do SQLite
 * e o DATETIME do MySQL se comportam igual.
 */
final class Horario
{
    private function __construct(private readonly DateTimeImmutable $momento)
    {
    }

    /** `Y-m-d H:i` ou `Y-m-d H:i:00`; null para formato ou data impossível (30/02 não vira 02/03). */
    public static function de(string $texto): ?self
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:00)?$/', $texto) !== 1) {
            return null;
        }

        $semSegundos = substr($texto, 0, 16);
        $momento = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $semSegundos, new DateTimeZone(RelogioDoSistema::FUSO));

        // Ida e volta: se o PHP "consertou" a data, o texto não bate.
        if ($momento === false || $momento->format('Y-m-d H:i') !== $semSegundos) {
            return null;
        }

        return new self($momento);
    }

    public function valor(): string
    {
        return $this->momento->format('Y-m-d H:i:00');
    }

    public function data(): string
    {
        return $this->momento->format('Y-m-d');
    }

    public function momento(): DateTimeImmutable
    {
        return $this->momento;
    }
}
