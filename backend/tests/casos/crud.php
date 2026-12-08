<?php

declare(strict_types=1);

/**
 * Casos de CRUD pela API: cada teste cria o próprio paciente com CPF inédito e
 * apaga no fim, para que a ordem não importe e o banco possa ter dados.
 */

function testeHealth(): int
{
    $resposta = api('GET', '/health');

    afirmarIgual(200, $resposta['status'], 'health responde 200');
    afirmarIgual(['status' => 'ok'], corpo($resposta), 'e informa que está de pé');

    return 2;
}

function testeLista(): int
{
    $resposta = api('GET', '/pacientes');
    $dados = corpo($resposta);

    afirmarIgual(200, $resposta['status'], 'a lista responde 200');
    afirmar('data é uma lista', is_array($dados['data'] ?? null));
    afirmarIgual(count($dados['data']), $dados['meta']['total'] ?? -1, 'meta.total conta a lista');

    return 3;
}

function testeBuscaPorNome(): int
{
    // Nome que só este teste cria; a busca vai sem acento e em maiúsculas.
    $id = cadastrar(paciente(['nome' => 'Íris Quintanilha Busca']));
    $outro = cadastrar(paciente(['nome' => 'Otávio Fora da Busca']));

    $resposta = api('GET', '/pacientes?busca=' . rawurlencode('IRIS QUINTANILHA'));
    $dados = corpo($resposta);

    afirmarIgual(200, $resposta['status'], 'busca responde 200');
    afirmarIgual(['Íris Quintanilha Busca'], array_column($dados['data'] ?? [], 'nome'), 'acha só o paciente buscado');
    afirmarIgual(1, $dados['meta']['total'] ?? -1, 'meta.total conta o resultado da busca');

    apagar($id);
    apagar($outro);

    return 3;
}

function testeCriar(): int
{
    $dados = paciente();
    $resposta = api('POST', '/pacientes', $dados);
    $criada = corpo($resposta)['data'] ?? [];

    afirmarIgual(201, $resposta['status'], 'criar responde 201');
    afirmarIgual(
        '/pacientes/' . ($criada['id'] ?? ''),
        $resposta['cabecalhos']['location'] ?? '',
        'com Location do recurso',
    );
    afirmar('devolve o id inteiro', is_int($criada['id'] ?? null));
    afirmarIgual(
        preg_replace('/\D+/', '', (string) $dados['cpf']),
        $criada['cpf'] ?? '',
        'e o CPF só com dígitos',
    );
    afirmarIgual($dados['nome'], $criada['nome'] ?? '', 'com o nome gravado');

    apagar((int) ($criada['id'] ?? 0));

    return 5;
}

function testeCriarInvalido(): int
{
    $resposta = api('POST', '/pacientes', ['nome' => '', 'cpf' => '123', 'rg' => '', 'nome_genitora' => '']);
    $erro = corpo($resposta)['error'] ?? [];

    afirmarIgual(422, $resposta['status'], 'dados inválidos respondem 422');
    afirmarIgual('validation_error', $erro['code'] ?? '', 'com code validation_error');
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'nome_genitora', 'data_nascimento', 'telefone'],
        array_keys($erro['fields'] ?? []),
        'e um erro por campo',
    );

    return 3;
}

function testeCpfRepetido(): int
{
    $dados = paciente();
    $id = cadastrar($dados);

    $repetido = api('POST', '/pacientes', paciente(['cpf' => $dados['cpf']]));
    $campos = corpo($repetido)['error']['fields'] ?? [];

    afirmarIgual(422, $repetido['status'], 'CPF repetido responde 422');
    afirmarIgual(
        'Já existe um paciente cadastrado com este CPF.',
        $campos['cpf'] ?? '',
        'com a mensagem no campo cpf',
    );

    $lista = corpo(api('GET', '/pacientes'))['data'] ?? [];
    $cpf = preg_replace('/\D+/', '', (string) $dados['cpf']);
    $mesmoCpf = array_filter($lista, static fn (array $item): bool => ($item['cpf'] ?? '') === $cpf);
    afirmarIgual(1, count($mesmoCpf), 'e só existe um paciente com esse CPF');

    apagar($id);

    return 3;
}

function testeBuscar(): int
{
    $dados = paciente();
    $id = cadastrar($dados);

    $encontrada = api('GET', '/pacientes/' . $id);
    $ausente = api('GET', '/pacientes/999999');

    afirmarIgual(200, $encontrada['status'], 'buscar responde 200');
    afirmarIgual($dados['nome'], corpo($encontrada)['data']['nome'] ?? '', 'com o paciente certo');
    $lido = corpo($encontrada)['data'] ?? [];
    afirmarIgual(
        ['1990-05-10', '11987654321', 'Unimed'],
        [$lido['data_nascimento'] ?? null, $lido['telefone'] ?? null, $lido['convenio'] ?? null],
        'com nascimento, telefone só com dígitos e convênio',
    );
    afirmarIgual(404, $ausente['status'], 'id ausente responde 404');
    afirmarIgual('not_found', corpo($ausente)['error']['code'] ?? '', 'com code not_found');

    apagar($id);

    return 5;
}

function testeAtualizar(): int
{
    $dados = paciente();
    $id = cadastrar($dados);

    $alterada = api('PUT', '/pacientes/' . $id, paciente(['nome' => 'Maria Santos', 'cpf' => $dados['cpf']]));
    $repetida = api('PUT', '/pacientes/999999', paciente());

    afirmarIgual(200, $alterada['status'], 'atualizar responde 200');
    afirmarIgual('Maria Santos', corpo($alterada)['data']['nome'] ?? '', 'devolve o estado novo');
    afirmarIgual(
        'Maria Santos',
        corpo(api('GET', '/pacientes/' . $id))['data']['nome'] ?? '',
        'e a alteração fica gravada',
    );
    afirmarIgual(404, $repetida['status'], 'atualizar id ausente responde 404');

    apagar($id);

    return 4;
}

function testeRemover(): int
{
    $id = cadastrar(paciente());

    $removida = api('DELETE', '/pacientes/' . $id);
    $depois = api('GET', '/pacientes/' . $id);

    afirmarIgual(204, $removida['status'], 'remover responde 204');
    afirmarIgual('', $removida['corpo'], 'sem corpo');
    afirmarIgual(404, $depois['status'], 'e o paciente some');

    return 3;
}
