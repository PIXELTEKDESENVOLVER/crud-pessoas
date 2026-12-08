<?php

declare(strict_types=1);

use App\Domain\Cpf;
use App\Domain\Paciente;

/**
 * Paciente para os testes de unidade, com padrões válidos para o que o caso
 * não está testando. (A suíte HTTP tem o seu próprio paciente() em apoioHttp.php.)
 *
 * @param array<string, string> $troca rg, nome_genitora, data_nascimento, telefone, convenio
 */
function pacienteDeTeste(?int $id, string $nome, string $cpf, array $troca = []): Paciente
{
    $campos = $troca + [
        'rg' => 'SP-1',
        'nome_genitora' => 'Mãe Teste',
        'data_nascimento' => '1990-05-10',
        'telefone' => '11987654321',
        'convenio' => '',
    ];

    return new Paciente(
        $id,
        $nome,
        new Cpf($cpf),
        $campos['rg'],
        $campos['nome_genitora'],
        $campos['data_nascimento'],
        $campos['telefone'],
        $campos['convenio'],
    );
}
