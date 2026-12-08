<?php

declare(strict_types=1);

namespace App\Domain;

/** Os números do painel, já calculados para "hoje" e "o mês" da clínica. */
final class Painel
{
    /**
     * @param ConsultaListada[] $agendaHoje todas as consultas de hoje, por hora
     * @param array<string, int> $porEspecialidade não canceladas do mês, maior primeiro
     */
    public function __construct(
        public readonly int $consultasHoje,
        public readonly int $aguardando,
        public readonly int $realizadasHoje,
        public readonly ?float $taxaFaltasMes,
        public readonly int $totalPacientes,
        public readonly array $agendaHoje,
        public readonly array $porEspecialidade,
    ) {
    }
}
