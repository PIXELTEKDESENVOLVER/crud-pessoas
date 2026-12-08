<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\ConsultaListada;
use App\Domain\Painel;

/** O JSON de GET /painel (5.3); as consultas saem no mesmo formato de /consultas. */
final class PainelPresenter
{
    /** @return array<string, mixed> */
    public static function toArray(Painel $painel): array
    {
        $porEspecialidade = [];

        foreach ($painel->porEspecialidade as $especialidade => $total) {
            $porEspecialidade[] = ['especialidade' => (string) $especialidade, 'total' => $total];
        }

        return [
            'consultas_hoje' => $painel->consultasHoje,
            'aguardando' => $painel->aguardando,
            'realizadas_hoje' => $painel->realizadasHoje,
            'taxa_faltas_mes' => $painel->taxaFaltasMes,
            'total_pacientes' => $painel->totalPacientes,
            'agenda_hoje' => array_map(
                static fn (ConsultaListada $consulta): array => ConsultaPresenter::toArray($consulta),
                $painel->agendaHoje,
            ),
            'por_especialidade' => $porEspecialidade,
        ];
    }
}
