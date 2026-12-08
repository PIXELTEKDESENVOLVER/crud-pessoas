<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\FiltroConsultas;
use App\Domain\Painel;
use App\Domain\StatusConsulta;
use App\Repository\ConsultaRepository;
use App\Repository\PainelRepository;
use App\Tempo\Relogio;

/**
 * O dashboard: decide pelo relógio o que é "hoje" e "o mês do calendário" e
 * monta os números. As contagens vêm prontas do PainelRepository; a agenda de
 * hoje é a mesma listagem de GET /consultas?data=.
 */
final class PainelService
{
    private const FORMATO = 'Y-m-d H:i:s';

    public function __construct(
        private readonly PainelRepository $painel,
        private readonly ConsultaRepository $consultas,
        private readonly Relogio $relogio,
    ) {
    }

    public function resumo(): Painel
    {
        $agora = $this->relogio->agora();
        $hoje = $agora->setTime(0, 0);
        $inicioDoMes = $hoje->modify('first day of this month');

        $doDia = $this->painel->statusEntre($hoje->format(self::FORMATO), $hoje->modify('+1 day')->format(self::FORMATO));
        $fimDoMes = $inicioDoMes->modify('first day of next month')->format(self::FORMATO);
        $doMes = $this->painel->statusEntre($inicioDoMes->format(self::FORMATO), $fimDoMes);

        return new Painel(
            array_sum($doDia) - $doDia[StatusConsulta::CANCELADA],
            $doDia[StatusConsulta::CONFIRMADA],
            $doDia[StatusConsulta::REALIZADA],
            self::taxaDeFaltas($doMes[StatusConsulta::REALIZADA], $doMes[StatusConsulta::FALTOU]),
            $this->painel->totalPacientes(),
            $this->consultas->listar(new FiltroConsultas(data: $agora->format('Y-m-d'))),
            $this->painel->especialidadesEntre($inicioDoMes->format(self::FORMATO), $fimDoMes),
        );
    }

    /** faltou ÷ (realizada + faltou), 4 casas; sem nenhuma das duas, não há taxa. */
    private static function taxaDeFaltas(int $realizadas, int $faltas): ?float
    {
        $base = $realizadas + $faltas;

        return $base === 0 ? null : round($faltas / $base, 4);
    }
}
