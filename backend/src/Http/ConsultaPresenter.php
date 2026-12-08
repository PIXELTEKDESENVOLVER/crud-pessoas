<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\ConsultaListada;

/** Converte a consulta no contrato JSON da API, com os nomes junto. */
final class ConsultaPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(ConsultaListada $listada): array
    {
        $consulta = $listada->consulta;

        return [
            'id' => $consulta->id(),
            'data_hora' => $consulta->dataHora()->valor(),
            'status' => $consulta->status(),
            'observacao' => $consulta->observacao(),
            'paciente' => ['id' => $consulta->pacienteId(), 'nome' => $listada->pacienteNome],
            'medico' => [
                'id' => $consulta->medicoId(),
                'nome' => $listada->medicoNome,
                'especialidade' => $listada->medicoEspecialidade,
            ],
            'criado_em' => $consulta->criadoEm(),
        ];
    }
}
