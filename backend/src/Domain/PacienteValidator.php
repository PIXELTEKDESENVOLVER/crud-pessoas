<?php

declare(strict_types=1);

namespace App\Domain;

use App\Tempo\Relogio;
use DateTimeImmutable;

/**
 * Validação de campos independente de HTTP e de banco de dados.
 * Devolve os dados normalizados e os erros por campo dentro de um
 * ValidationResult, sem arrays soltos.
 */
final class PacienteValidator implements PacienteValidatorInterface
{
    private const NOME_MINIMO = 3;
    private const NOME_MAXIMO = 120;
    private const RG_MINIMO = 4;
    private const RG_MAXIMO = 20;
    private const CONVENIO_MAXIMO = 60;
    private const IDADE_MAXIMA = 130;

    /** O relógio diz qual é "hoje" (fuso da clínica) para a data de nascimento. */
    public function __construct(private readonly Relogio $relogio)
    {
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult
    {
        $normalizados = [
            'nome' => $this->normalizarEspacos($this->texto($dados, 'nome')),
            'cpf' => preg_replace('/\D+/', '', $this->texto($dados, 'cpf')) ?? '',
            'rg' => $this->texto($dados, 'rg'),
            'nome_genitora' => $this->normalizarEspacos($this->texto($dados, 'nome_genitora')),
            'data_nascimento' => $this->texto($dados, 'data_nascimento'),
            'telefone' => preg_replace('/\D+/', '', $this->texto($dados, 'telefone')) ?? '',
            'convenio' => $this->normalizarEspacos($this->texto($dados, 'convenio')),
        ];

        $erros = array_filter(
            [
                'nome' => $this->validarNome($normalizados['nome'], 'nome'),
                'cpf' => $this->validarCpf(new Cpf($normalizados['cpf'])),
                'rg' => $this->validarRg($normalizados['rg']),
                'nome_genitora' => $this->validarNome($normalizados['nome_genitora'], 'nome da genitora'),
                'data_nascimento' => $this->validarNascimento($normalizados['data_nascimento']),
                'telefone' => $this->validarTelefone($normalizados['telefone']),
                'convenio' => mb_strlen($normalizados['convenio']) > self::CONVENIO_MAXIMO
                    ? sprintf('O convênio deve ter no máximo %d caracteres.', self::CONVENIO_MAXIMO)
                    : null,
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

        return is_scalar($valor) ? trim((string) $valor) : '';
    }

    private function normalizarEspacos(string $valor): string
    {
        return preg_replace('/\s+/u', ' ', $valor) ?? $valor;
    }

    private function validarNome(string $nome, string $rotulo): ?string
    {
        if ($nome === '') {
            return sprintf('O %s é obrigatório.', $rotulo);
        }

        if (mb_strlen($nome) < self::NOME_MINIMO) {
            return sprintf('O %s deve ter no mínimo %d caracteres.', $rotulo, self::NOME_MINIMO);
        }

        if (mb_strlen($nome) > self::NOME_MAXIMO) {
            return sprintf('O %s deve ter no máximo %d caracteres.', $rotulo, self::NOME_MAXIMO);
        }

        if (preg_match("/^[\p{L}][\p{L} '.-]*$/u", $nome) !== 1) {
            return sprintf('O %s contém caracteres inválidos.', $rotulo);
        }

        return null;
    }

    private function validarCpf(Cpf $cpf): ?string
    {
        if ($cpf->digitos() === '') {
            return 'O CPF é obrigatório.';
        }

        if (strlen($cpf->digitos()) !== 11) {
            return 'O CPF deve conter 11 dígitos.';
        }

        if (!$cpf->valido()) {
            return 'O CPF informado é inválido.';
        }

        return null;
    }

    private function validarRg(string $rg): ?string
    {
        if ($rg === '') {
            return 'O RG é obrigatório.';
        }

        if (mb_strlen($rg) < self::RG_MINIMO || mb_strlen($rg) > self::RG_MAXIMO) {
            return sprintf('O RG deve ter entre %d e %d caracteres.', self::RG_MINIMO, self::RG_MAXIMO);
        }

        if (preg_match('#^[A-Za-z0-9./\- ]+$#', $rg) !== 1) {
            return 'O RG contém caracteres inválidos.';
        }

        return null;
    }

    private function validarNascimento(string $data): ?string
    {
        if ($data === '') {
            return 'A data de nascimento é obrigatória.';
        }

        $hoje = $this->relogio->agora()->setTime(0, 0);
        $nascimento = DateTimeImmutable::createFromFormat('!Y-m-d', $data, $hoje->getTimezone());

        // O PHP "ajeita" 2023-02-29 para 1º de março; comparar o texto de volta recusa isso.
        if ($nascimento === false || $nascimento->format('Y-m-d') !== $data) {
            return 'Informe a data de nascimento no formato AAAA-MM-DD.';
        }

        if ($nascimento > $hoje) {
            return 'A data de nascimento não pode ser no futuro.';
        }

        if ($nascimento < $hoje->modify(sprintf('-%d years', self::IDADE_MAXIMA))) {
            return sprintf('A data de nascimento não pode ser de mais de %d anos atrás.', self::IDADE_MAXIMA);
        }

        return null;
    }

    /** Já recebe só os dígitos: DDD (sem começar com 0) + 8 ou 9 dígitos. */
    private function validarTelefone(string $digitos): ?string
    {
        if ($digitos === '') {
            return 'O telefone é obrigatório.';
        }

        if (preg_match('/^[1-9]\d{9,10}$/', $digitos) !== 1) {
            return 'Informe o telefone com DDD (10 ou 11 dígitos).';
        }

        return null;
    }
}
