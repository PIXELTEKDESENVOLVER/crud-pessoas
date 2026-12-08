<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Paciente;

/**
 * Converte a entidade no contrato JSON da API.
 * Fica na camada HTTP para que o domínio não conheça o formato de resposta.
 */
final class PacientePresenter
{
    /**
     * @return array{id: int|null, nome: string, cpf: string, rg: string, nome_genitora: string, criado_em: string|null}
     */
    public static function toArray(Paciente $paciente): array
    {
        return [
            'id' => $paciente->id(),
            'nome' => $paciente->nome(),
            'cpf' => $paciente->cpf()->digitos(),
            'rg' => $paciente->rg(),
            'nome_genitora' => $paciente->nomeGenitora(),
            'data_nascimento' => $paciente->dataNascimento(),
            'telefone' => $paciente->telefone(),
            'convenio' => $paciente->convenio(),
            'criado_em' => $paciente->criadoEm(),
        ];
    }
}
