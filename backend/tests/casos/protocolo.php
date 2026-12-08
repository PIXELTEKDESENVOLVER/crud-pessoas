<?php

declare(strict_types=1);

/**
 * Casos de protocolo: o que a API responde quando o pedido não é um CRUD
 * feliz — rota, verbo, corpo, CORS e cabeçalhos.
 */

function testeRotaInexistente(): int
{
    $resposta = api('GET', '/nao-existe');

    afirmarIgual(404, $resposta['status'], 'rota inexistente responde 404');
    afirmarIgual('route_not_found', corpo($resposta)['error']['code'] ?? '', 'com code route_not_found');

    return 2;
}

function testeRotaAntigaDePessoas(): int
{
    // Etapa 2a: a rota virou /pacientes. Cliente antigo recebe 404 claro, não 500.
    $resposta = api("GET", "/pessoas");

    afirmarIgual(404, $resposta["status"], "rota antiga /pessoas responde 404");
    afirmarIgual("route_not_found", corpo($resposta)["error"]["code"] ?? "", "com code route_not_found");

    return 2;
}

function testeMetodoNaoPermitido(): int
{
    $resposta = api('PUT', '/pacientes', paciente());

    afirmarIgual(405, $resposta['status'], 'verbo não suportado na rota responde 405');
    afirmarContem('GET', $resposta['cabecalhos']['allow'] ?? '', 'com os verbos aceitos no Allow');

    return 2;
}

function testeJsonInvalido(): int
{
    $resposta = requisitar(URL . '/pacientes', 'POST', '{"nome":', comToken([
        'Content-Type' => 'application/json',
    ]));

    afirmarIgual(400, $resposta['status'], 'JSON quebrado responde 400');
    afirmarIgual('invalid_json', corpo($resposta)['error']['code'] ?? '', 'com code invalid_json');

    return 2;
}

function testeTipoDeConteudo(): int
{
    $resposta = requisitar(URL . '/pacientes', 'POST', '{"nome":"x"}', comToken([
        'Content-Type' => 'text/plain',
    ]));

    afirmarIgual(415, $resposta['status'], 'corpo sem Content-Type JSON responde 415');
    afirmarIgual(
        'unsupported_media_type',
        corpo($resposta)['error']['code'] ?? '',
        'com code unsupported_media_type',
    );
    afirmarContem(
        'application/json',
        corpo($resposta)['error']['message'] ?? '',
        'e a mensagem ensina o cabeçalho certo',
    );

    $semCorpo = requisitar(URL . '/pacientes', 'POST', null, comToken());

    afirmarIgual(
        415,
        $semCorpo['status'],
        'POST sem corpo e sem Content-Type também é 415, não 422',
    );

    return 4;
}

function testeTipoDeConteudoSemCaixa(): int
{
    // O nome do tipo é case-insensitive (RFC 9110); "Application/JSON" vale.
    $resposta = requisitar(URL . '/pacientes', 'POST', '{"nome":', comToken([
        'Content-Type' => 'Application/JSON; charset=UTF-8',
    ]));

    afirmarIgual(
        400,
        $resposta['status'],
        'Content-Type em outra caixa é aceito: o corpo quebrado é que responde 400',
    );
    afirmarIgual('invalid_json', corpo($resposta)['error']['code'] ?? '', 'com code invalid_json');
    afirmar(
        'em vez de 415',
        $resposta['status'] !== 415,
    );

    return 3;
}

function testeIdNaoNumerico(): int
{
    // A rota declara {id:int}: o valor não numérico nem chega ao controller.
    foreach (['/pacientes/abc', '/pacientes/1abc', '/pacientes/12.5'] as $caminho) {
        $resposta = api('GET', $caminho);

        afirmarIgual(404, $resposta['status'], "$caminho responde 404");
        afirmarIgual(
            'route_not_found',
            corpo($resposta)['error']['code'] ?? '',
            "$caminho usa route_not_found, não not_found",
        );
    }

    $inexistente = api('GET', '/pacientes/999999');

    afirmarIgual(404, $inexistente['status'], 'id numérico inexistente responde 404');
    afirmarIgual(
        'not_found',
        corpo($inexistente)['error']['code'] ?? '',
        'mas com not_found: a rota casou, o paciente é que não existe',
    );

    return 7;
}

function testeCors(): int
{
    $preflight = requisitar(URL . '/pacientes', 'OPTIONS', null, [
        'Origin' => ORIGEM,
        'Access-Control-Request-Method' => 'PATCH',
    ]);
    $permitida = api('GET', '/pacientes', null, ['Origin' => ORIGEM]);
    $estranha = api('GET', '/pacientes', null, ['Origin' => 'http://invasor.example']);

    afirmarIgual(204, $preflight['status'], 'preflight responde 204');
    afirmarIgual(
        ORIGEM,
        $preflight['cabecalhos']['access-control-allow-origin'] ?? '',
        'autorizando a origem do frontend',
    );
    afirmarContem(
        'PUT',
        $preflight['cabecalhos']['access-control-allow-methods'] ?? '',
        'e os verbos que a API aceita',
    );
    afirmarContem(
        'PATCH',
        $preflight['cabecalhos']['access-control-allow-methods'] ?? '',
        'inclusive PATCH, da troca de status (Etapa 4)',
    );
    afirmarContem(
        'Authorization',
        $preflight['cabecalhos']['access-control-allow-headers'] ?? '',
        'e o cabeçalho Authorization, do login (Etapa 6)',
    );
    afirmarIgual(
        ORIGEM,
        $permitida['cabecalhos']['access-control-allow-origin'] ?? '',
        'a resposta normal também traz o cabeçalho',
    );
    afirmar(
        'origem não autorizada não recebe o cabeçalho',
        !isset($estranha['cabecalhos']['access-control-allow-origin']),
    );

    return 7;
}

function testeConteudoJson(): int
{
    $resposta = api('GET', '/health');

    afirmarContem('application/json', $resposta['cabecalhos']['content-type'] ?? '', 'responde como JSON');
    afirmarIgual('nosniff', $resposta['cabecalhos']['x-content-type-options'] ?? '', 'e manda nosniff');

    return 2;
}
