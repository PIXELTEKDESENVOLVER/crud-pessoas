<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Medico;

/** Converte o médico no contrato JSON da API. */
final class MedicoPresenter
{
    /**
     * @return array<string, int|string|bool|null>
     */
    public static function toArray(Medico $medico): array
    {
        return [
            'id' => $medico->id(),
            'nome' => $medico->nome(),
            'crm_numero' => $medico->crmNumero(),
            'crm_uf' => $medico->crmUf(),
            'especialidade' => $medico->especialidade(),
            'ativo' => $medico->ativo(),
            'criado_em' => $medico->criadoEm(),
        ];
    }
}
