<?php

declare(strict_types=1);

namespace App\Domain;

use App\Exception\ValidationException;
use DateTimeImmutable;

/**
 * Filtros de GET /consultas. null quer dizer "sem filtro".
 * A validação da query string fica aqui, e não no controller.
 */
final class FiltroConsultas
{
    public function __construct(
        public readonly ?string $data = null,
        public readonly ?int $medicoId = null,
        public readonly ?int $pacienteId = null,
        public readonly ?string $status = null,
    ) {
    }

    /**
     * @param array<string, ?string> $query chaves data, medico_id, paciente_id e status
     */
    public static function daQuery(array $query): self
    {
        $data = self::preenchido($query['data'] ?? null);
        $medico = self::preenchido($query['medico_id'] ?? null);
        $paciente = self::preenchido($query['paciente_id'] ?? null);
        $status = self::preenchido($query['status'] ?? null);
        $medicoId = $medico === null ? null : ConsultaValidator::idPositivo($medico);
        $pacienteId = $paciente === null ? null : ConsultaValidator::idPositivo($paciente);

        $erros = array_filter([
            'data' => $data !== null && !self::dataValida($data) ? 'Informe a data no formato AAAA-MM-DD.' : null,
            'medico_id' => $medico !== null && $medicoId === null ? 'Informe um número de identificação válido.' : null,
            'paciente_id' => $paciente !== null && $pacienteId === null ? 'Informe um número de identificação válido.' : null,
            'status' => $status !== null && !StatusConsulta::valido($status) ? StatusConsulta::MENSAGEM_INVALIDO : null,
        ]);

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return new self($data, $medicoId, $pacienteId, $status);
    }

    private static function preenchido(?string $valor): ?string
    {
        $valor = $valor === null ? null : trim($valor);

        return $valor === '' ? null : $valor;
    }

    private static function dataValida(string $data): bool
    {
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $data);

        return $dia !== false && $dia->format('Y-m-d') === $data;
    }
}
