<?php

declare(strict_types=1);

/**
 * /medicos e /especialidades vistos de fora. Cada teste cria médicos com um
 * CRM inédito (número aleatório de 7 dígitos) e apaga no fim.
 */

function crmNovo(): string
{
    return (string) random_int(1000000, 9999999);
}

/**
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function medico(array $troca = []): array
{
    return $troca + [
        'nome' => 'Carlos Pereira',
        'crm_numero' => crmNovo(),
        'crm_uf' => 'SP',
        'especialidade' => 'Cardiologia',
    ];
}

function testeMedicos(): int
{
    $dados = medico(['crm_uf' => 'sp']);
    $criado = api('POST', '/medicos', $dados);
    $medico = corpo($criado)['data'] ?? [];
    $id = (int) ($medico['id'] ?? 0);

    afirmarIgual(201, $criado['status'], 'criar médico responde 201');
    afirmarIgual('/medicos/' . $id, $criado['cabecalhos']['location'] ?? '', 'com Location');
    afirmarIgual(
        [$dados['nome'], $dados['crm_numero'], 'SP', 'Cardiologia', true],
        [$medico['nome'] ?? '', $medico['crm_numero'] ?? '', $medico['crm_uf'] ?? '', $medico['especialidade'] ?? '', $medico['ativo'] ?? null],
        'devolve os campos, UF em maiúsculas e ativo true',
    );
    afirmar('com criado_em', is_string($medico['criado_em'] ?? null));

    $buscado = api('GET', '/medicos/' . $id);
    afirmarIgual($medico, corpo($buscado)['data'] ?? [], 'buscar devolve o mesmo médico');

    $desativado = api('PUT', '/medicos/' . $id, ['ativo' => false] + $dados);
    afirmarIgual([200, false], [$desativado['status'], corpo($desativado)['data']['ativo'] ?? null], 'PUT com ativo false desativa');

    $removido = api('DELETE', '/medicos/' . $id);
    afirmarIgual([204, 404], [$removido['status'], api('GET', '/medicos/' . $id)['status']], 'remover responde 204 e o médico some');

    return 7;
}

function testeMedicoInvalido(): int
{
    $resposta = api('POST', '/medicos', ['nome' => '', 'crm_numero' => '12', 'crm_uf' => 'XX', 'especialidade' => 'Urologia']);
    $erro = corpo($resposta)['error'] ?? [];

    afirmarIgual(422, $resposta['status'], 'médico inválido responde 422');
    afirmarIgual(['nome', 'crm_numero', 'crm_uf', 'especialidade'], array_keys($erro['fields'] ?? []), 'um erro por campo');

    return 2;
}

function testeCrmRepetido(): int
{
    $dados = medico();
    $primeiro = cadastrarMedico($dados);
    $outraUf = cadastrarMedico(['crm_uf' => 'RJ', 'nome' => 'Diana Rocha'] + $dados);
    $repetido = api('POST', '/medicos', ['nome' => 'Outro Médico'] + $dados);

    afirmarIgual(
        [422, ['crm_numero' => 'Já existe um médico com este CRM nesta UF.']],
        [$repetido['status'], corpo($repetido)['error']['fields'] ?? []],
        'CRM repetido na mesma UF responde 422 no campo crm_numero',
    );
    afirmar('o mesmo número em outra UF foi aceito', $outraUf > 0);

    apagarMedico($primeiro);
    apagarMedico($outraUf);

    return 2;
}

function testeMedicosAtivos(): int
{
    $ativo = cadastrarMedico(medico(['nome' => 'Ativo Teste']));
    $inativo = cadastrarMedico(medico(['nome' => 'Inativo Teste', 'ativo' => false]));

    $ids = static fn (array $resposta): array => array_column(corpo($resposta)['data'] ?? [], 'id');
    $todos = $ids(api('GET', '/medicos'));
    $soAtivos = $ids(api('GET', '/medicos?ativos=1'));

    afirmar('a lista completa traz os dois', in_array($ativo, $todos, true) && in_array($inativo, $todos, true));
    afirmar('?ativos=1 traz o ativo e não o inativo', in_array($ativo, $soAtivos, true) && !in_array($inativo, $soAtivos, true));

    apagarMedico($ativo);
    apagarMedico($inativo);

    return 2;
}

function testeEspecialidades(): int
{
    $resposta = api('GET', '/especialidades');

    afirmarIgual(
        [200, ['Clínica Geral', 'Cardiologia', 'Pediatria', 'Dermatologia', 'Ortopedia', 'Ginecologia', 'Neurologia', 'Psiquiatria']],
        [$resposta['status'], corpo($resposta)['data'] ?? []],
        'GET /especialidades devolve a lista fixa',
    );

    return 1;
}

function testeMedicoIdNaoNumerico(): int
{
    afirmarIgual(404, api('GET', '/medicos/abc')['status'], 'GET /medicos/abc responde 404');

    return 1;
}

/**
 * @param array<string, mixed> $dados
 */
function cadastrarMedico(array $dados): int
{
    return (int) (corpo(api('POST', '/medicos', $dados))['data']['id'] ?? 0);
}

function apagarMedico(int $id): void
{
    api('DELETE', '/medicos/' . $id);
}
