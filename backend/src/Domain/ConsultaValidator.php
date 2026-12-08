<?php

declare(strict_types=1);

namespace App\Domain;

use App\Tempo\Relogio;

/**
 * Valida e normaliza a consulta nova: ids, grade de horários (30 min, segunda
 * a sábado, 07:00–18:30), nada no passado e observação opcional.
 * Existência do paciente e do médico e os conflitos ficam no serviço.
 */
final class ConsultaValidator
{
    private const MAX_OBSERVACAO = 500;

    public function __construct(private readonly Relogio $relogio)
    {
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult
    {
        $pacienteId = self::idPositivo($dados['paciente_id'] ?? null);
        $medicoId = self::idPositivo($dados['medico_id'] ?? null);
        $textoDataHora = is_string($dados['data_hora'] ?? null) ? trim($dados['data_hora']) : '';
        $horario = Horario::de($textoDataHora);
        $observacao = $dados['observacao'] ?? '';

        $erros = array_filter(
            [
                'paciente_id' => $pacienteId === null ? 'Escolha um paciente.' : null,
                'medico_id' => $medicoId === null ? 'Escolha um médico.' : null,
                'data_hora' => $this->erroDeHorario($textoDataHora, $horario),
                'observacao' => $this->erroDeObservacao($observacao),
            ],
            static fn (?string $erro): bool => $erro !== null,
        );

        return new ValidationResult([
            'paciente_id' => $pacienteId,
            'medico_id' => $medicoId,
            'data_hora' => $horario,
            'observacao' => is_string($observacao) ? trim($observacao) : '',
        ], $erros);
    }

    /** Inteiro positivo, em JSON (3) ou em texto só de dígitos ("3"); qualquer outra coisa é null. */
    public static function idPositivo(mixed $valor): ?int
    {
        if (is_int($valor)) {
            return $valor > 0 ? $valor : null;
        }

        if (is_string($valor) && preg_match('/^\d{1,9}$/', $valor) === 1 && (int) $valor > 0) {
            return (int) $valor;
        }

        return null;
    }

    private function erroDeHorario(string $texto, ?Horario $horario): ?string
    {
        if ($texto === '') {
            return 'A data e o horário são obrigatórios.';
        }

        if ($horario === null) {
            return 'Informe a data e o horário no formato AAAA-MM-DD HH:MM.';
        }

        $momento = $horario->momento();
        $minutos = (int) $momento->format('G') * 60 + (int) $momento->format('i');

        return match (true) {
            !in_array($momento->format('i'), ['00', '30'], true) => 'Os horários são de 30 em 30 minutos (minuto 00 ou 30).',
            $momento->format('N') === '7' => 'A clínica não atende aos domingos.',
            $minutos < 7 * 60 || $minutos > 18 * 60 + 30 => 'Atendimento das 07:00 às 18:30 (último horário).',
            $momento < $this->relogio->agora() => 'Não é possível marcar uma consulta no passado.',
            default => null,
        };
    }

    private function erroDeObservacao(mixed $observacao): ?string
    {
        if (!is_string($observacao)) {
            return 'A observação deve ser um texto.';
        }

        return mb_strlen(trim($observacao)) > self::MAX_OBSERVACAO
            ? 'A observação pode ter no máximo 500 caracteres.'
            : null;
    }
}
