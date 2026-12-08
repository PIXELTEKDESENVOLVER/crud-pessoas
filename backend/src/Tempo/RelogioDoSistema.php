<?php

declare(strict_types=1);

namespace App\Tempo;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A hora real, sempre no fuso da clínica. O fuso é explícito para não
 * depender do date.timezone do php.ini (que no container é UTC).
 */
final class RelogioDoSistema implements Relogio
{
    public const FUSO = 'America/Sao_Paulo';

    public function agora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::FUSO));
    }

    /**
     * Formato gravado em criado_em/atualizado_em: UTC, ISO 8601, igual nos
     * dois bancos (nenhuma função de data do SQL é usada).
     */
    public static function carimboUtc(DateTimeImmutable $momento): string
    {
        return $momento->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
