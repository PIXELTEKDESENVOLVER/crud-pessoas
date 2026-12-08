<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Os status da consulta e as transições permitidas (design 5.2).
 * realizada, cancelada e faltou são finais.
 */
final class StatusConsulta
{
    public const AGENDADA = 'agendada';
    public const CONFIRMADA = 'confirmada';
    public const REALIZADA = 'realizada';
    public const CANCELADA = 'cancelada';
    public const FALTOU = 'faltou';

    public const TODOS = [self::AGENDADA, self::CONFIRMADA, self::REALIZADA, self::CANCELADA, self::FALTOU];

    public const MENSAGEM_INVALIDO = 'Informe um status válido: agendada, confirmada, realizada, cancelada ou faltou.';

    private const TRANSICOES = [
        self::AGENDADA => [self::CONFIRMADA, self::CANCELADA, self::FALTOU],
        self::CONFIRMADA => [self::REALIZADA, self::CANCELADA],
    ];

    public static function valido(string $status): bool
    {
        return in_array($status, self::TODOS, true);
    }

    public static function podeIr(string $de, string $para): bool
    {
        return in_array($para, self::TRANSICOES[$de] ?? [], true);
    }

    /** A regra de tempo da transição para `$para`, pelo relógio da clínica; null se não houver bloqueio. */
    public static function bloqueioDeTempo(string $para, Horario $horario, DateTimeImmutable $agora): ?string
    {
        $chegou = $agora >= $horario->momento();

        return match ($para) {
            self::CONFIRMADA => $agora->format('Y-m-d') === $horario->data()
                ? null
                : 'Só é possível confirmar a chegada no dia da consulta.',
            self::FALTOU => $chegou ? null : 'Só é possível registrar a falta a partir do horário da consulta.',
            self::REALIZADA => $chegou ? null : 'Só é possível concluir a partir do horário da consulta.',
            default => null,
        };
    }
}
