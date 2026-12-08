<?php

declare(strict_types=1);

use App\Domain\Especialidades;
use App\Domain\MedicoValidator;
use App\Domain\Ufs;

/**
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function dadosMedicoValidos(array $troca = []): array
{
    return $troca + [
        'nome' => 'Carlos Pereira',
        'crm_numero' => '123456',
        'crm_uf' => 'SP',
        'especialidade' => 'Cardiologia',
    ];
}

function testeValidacaoMedico(): int
{
    $casos = 0;
    $validador = new MedicoValidator();

    afirmarIgual(
        ['Clínica Geral', 'Cardiologia', 'Pediatria', 'Dermatologia', 'Ortopedia', 'Ginecologia', 'Neurologia', 'Psiquiatria'],
        Especialidades::TODAS,
        'lista fixa de especialidades, nesta ordem',
    );
    $casos++;

    afirmarIgual(27, count(Ufs::TODAS), 'as 27 UFs');
    $casos++;

    $resultado = $validador->validar(dadosMedicoValidos(['nome' => '  Carlos   Pereira ', 'crm_uf' => ' sp ']));
    afirmarIgual([], $resultado->erros(), 'aceita um médico válido');
    afirmarIgual('Carlos Pereira', $resultado->dados()['nome'], 'colapsa espaços do nome');
    afirmarIgual('SP', $resultado->dados()['crm_uf'], 'UF em maiúsculas');
    $casos += 3;

    $zero = $validador->validar(dadosMedicoValidos(['crm_numero' => ' 0123 ']));
    afirmarIgual([], $zero->erros(), 'CRM com zero à esquerda é aceito');
    afirmarIgual('0123', $zero->dados()['crm_numero'], 'zero à esquerda fica');
    $casos += 2;

    $recusas = [
        ['nome vazio', ['nome' => ''], 'nome', 'O nome é obrigatório.'],
        ['nome curto', ['nome' => 'Al'], 'nome', 'O nome deve ter no mínimo 3 caracteres.'],
        ['nome com número', ['nome' => 'Carlos 2'], 'nome', 'O nome contém caracteres inválidos.'],
        ['CRM vazio', ['crm_numero' => ''], 'crm_numero', 'O número do CRM é obrigatório.'],
        ['CRM com 3 dígitos', ['crm_numero' => '123'], 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
        ['CRM com 8 dígitos', ['crm_numero' => '12345678'], 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
        ['CRM com espaço no meio', ['crm_numero' => '12 34'], 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
        ['CRM com letra', ['crm_numero' => '1234a'], 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
        ['UF vazia', ['crm_uf' => ''], 'crm_uf', 'A UF do CRM é obrigatória.'],
        ['UF inexistente', ['crm_uf' => 'XX'], 'crm_uf', 'Informe uma UF válida.'],
        ['especialidade vazia', ['especialidade' => ' '], 'especialidade', 'A especialidade é obrigatória.'],
        ['especialidade fora da lista', ['especialidade' => 'Urologia'], 'especialidade', 'Escolha uma especialidade da lista.'],
        ['especialidade em minúsculas', ['especialidade' => 'cardiologia'], 'especialidade', 'Escolha uma especialidade da lista.'],
        ['ativo como texto "true"', ['ativo' => 'true'], 'ativo', 'O campo ativo deve ser verdadeiro ou falso.'],
        ['ativo como 1', ['ativo' => 1], 'ativo', 'O campo ativo deve ser verdadeiro ou falso.'],
        ['ativo como "0"', ['ativo' => '0'], 'ativo', 'O campo ativo deve ser verdadeiro ou falso.'],
    ];

    foreach ($recusas as [$descricao, $troca, $campo, $mensagem]) {
        afirmarIgual([$campo => $mensagem], $validador->validar(dadosMedicoValidos($troca))->erros(), "recusa $descricao");
        $casos++;
    }

    $comAtivo = $validador->validar(dadosMedicoValidos(['ativo' => false]));
    afirmarIgual([], $comAtivo->erros(), 'ativo false é aceito');
    afirmarIgual(false, $comAtivo->dados()['ativo'], 'ativo false passa adiante');
    afirmarIgual(true, $validador->validar(dadosMedicoValidos(['ativo' => true]))->dados()['ativo'], 'ativo true passa adiante');
    afirmar('sem ativo, a chave não aparece', !array_key_exists('ativo', $validador->validar(dadosMedicoValidos())->dados()));
    $casos += 4;

    afirmarIgual(
        ['nome', 'crm_numero', 'crm_uf', 'especialidade'],
        array_keys($validador->validar([])->erros()),
        'um erro por campo obrigatório',
    );
    $casos++;

    return $casos;
}
