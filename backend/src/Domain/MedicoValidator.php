<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Valida e normaliza o médico. `ativo` é opcional: se vier, tem de ser booleano
 * JSON (true/false) — "true", 1 ou "0" são recusados, sem adivinhar.
 * Ausente, não aparece nos dados: quem decide o padrão é o serviço.
 */
final class MedicoValidator
{
    /**
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult
    {
        $normalizados = [
            'nome' => preg_replace('/\s+/u', ' ', $this->texto($dados, 'nome')) ?? '',
            'crm_numero' => $this->texto($dados, 'crm_numero'),
            'crm_uf' => strtoupper($this->texto($dados, 'crm_uf')),
            'especialidade' => $this->texto($dados, 'especialidade'),
        ];

        $erroAtivo = null;

        if (array_key_exists('ativo', $dados)) {
            if (is_bool($dados['ativo'])) {
                $normalizados['ativo'] = $dados['ativo'];
            } else {
                $erroAtivo = 'O campo ativo deve ser verdadeiro ou falso.';
            }
        }

        $erros = array_filter(
            [
                'nome' => RegraNome::validar($normalizados['nome'], 'nome'),
                'crm_numero' => $this->validarCrm($normalizados['crm_numero']),
                'crm_uf' => $this->validarUf($normalizados['crm_uf']),
                'especialidade' => $this->validarEspecialidade($normalizados['especialidade']),
                'ativo' => $erroAtivo,
            ],
            static fn (?string $erro): bool => $erro !== null,
        );

        return new ValidationResult($normalizados, $erros);
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function texto(array $dados, string $campo): string
    {
        $valor = $dados[$campo] ?? '';

        return is_scalar($valor) && !is_bool($valor) ? trim((string) $valor) : '';
    }

    private function validarCrm(string $numero): ?string
    {
        if ($numero === '') {
            return 'O número do CRM é obrigatório.';
        }

        return preg_match('/^\d{4,7}$/', $numero) === 1 ? null : 'O número do CRM deve ter de 4 a 7 dígitos.';
    }

    private function validarUf(string $uf): ?string
    {
        if ($uf === '') {
            return 'A UF do CRM é obrigatória.';
        }

        return in_array($uf, Ufs::TODAS, true) ? null : 'Informe uma UF válida.';
    }

    private function validarEspecialidade(string $especialidade): ?string
    {
        if ($especialidade === '') {
            return 'A especialidade é obrigatória.';
        }

        return in_array($especialidade, Especialidades::TODAS, true) ? null : 'Escolha uma especialidade da lista.';
    }
}
