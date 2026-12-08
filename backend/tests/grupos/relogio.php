<?php

declare(strict_types=1);

use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

/**
 * O relógio injetável: o fixo prende o tempo nos testes, o do sistema
 * responde no fuso da clínica, e o carimbo de gravação sai sempre em UTC.
 */
function testeRelogio(): int
{
    $casos = 0;
    $saoPaulo = new DateTimeZone('America/Sao_Paulo');

    $fixo = new RelogioFixo(new DateTimeImmutable('2026-12-07 09:30:00', $saoPaulo));
    afirmarIgual('2026-12-07 09:30', $fixo->agora()->format('Y-m-d H:i'), 'o relógio fixo devolve o momento dado');
    $casos++;
    afirmar('e devolve sempre o mesmo momento', $fixo->agora() == $fixo->agora());
    $casos++;

    afirmarIgual(
        'America/Sao_Paulo',
        (new RelogioDoSistema())->agora()->getTimezone()->getName(),
        'o relógio do sistema responde no fuso da clínica',
    );
    $casos++;

    afirmarIgual(
        '2026-12-08T00:30:00Z',
        RelogioDoSistema::carimboUtc(new DateTimeImmutable('2026-12-07 21:30:00', $saoPaulo)),
        'o carimbo de gravação converte para UTC no formato ISO',
    );
    $casos++;

    return $casos;
}
