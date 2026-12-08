<?php

declare(strict_types=1);

use App\Domain\Cpf;
use App\Domain\Paciente;
use App\Exception\HttpException;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\ErrorHandler;
use App\Repository\PdoPacienteRepository;

/**
 * O tradutor de exceções: status, código, campos e cabeçalho Allow.
 * Estes casos fixam o contrato JSON de erro que o frontend consome.
 */
function testeErros(): int
{
    $casos = 0;
    $handler = new ErrorHandler();

    $validacao = $handler->toResponse(new ValidationException(['cpf' => 'O CPF é obrigatório.']));
    afirmarIgual(422, $validacao->status, 'validação responde 422');
    $casos++;
    afirmarIgual('validation_error', $validacao->body['error']['code'] ?? '', 'com code validation_error');
    $casos++;
    afirmarIgual(
        ['cpf' => 'O CPF é obrigatório.'],
        $validacao->body['error']['fields'] ?? [],
        'e o mapa campo => mensagem',
    );
    $casos++;
    afirmarContem(
        'application/json',
        $validacao->headers['Content-Type'] ?? '',
        'sempre como JSON',
    );
    $casos++;

    $metodo = $handler->toResponse(new MethodNotAllowedException(['GET', 'POST']));
    afirmarIgual([405, 'method_not_allowed'], [$metodo->status, $metodo->body['error']['code'] ?? ''], 'método errado responde 405');
    $casos++;
    afirmarIgual('GET, POST', $metodo->headers['Allow'] ?? '', 'com a lista de verbos no cabeçalho Allow');
    $casos++;

    $ausente = $handler->toResponse(new NotFoundException('Paciente não encontrado.'));
    afirmarIgual(
        [404, 'not_found', 'Paciente não encontrado.'],
        [$ausente->status, $ausente->body['error']['code'] ?? '', $ausente->body['error']['message'] ?? ''],
        'recurso ausente responde 404 com a mensagem da exceção',
    );
    $casos++;

    $json = $handler->toResponse(
        new HttpException(400, 'invalid_json', 'O corpo da requisição não é um JSON válido.'),
    );
    afirmarIgual([400, 'invalid_json'], [$json->status, $json->body['error']['code'] ?? ''], 'JSON inválido responde 400');
    $casos++;

    $conflito = null;

    try {
        (new PdoPacienteRepository($pdo = bancoEmMemoria(), relogioDeTeste()))
            ->criar(pacienteDeTeste(null, 'Maria da Silva', '11144477735', ['rg' => 'MG-1234', 'nome_genitora' => 'Ana Lima']));
        (new PdoPacienteRepository($pdo, relogioDeTeste()))
            ->criar(pacienteDeTeste(null, 'Outro Paciente', '11144477735', ['rg' => 'MG-1', 'nome_genitora' => 'Ana']));
        afirmar('o UNIQUE do schema deveria recusar o CPF repetido', false);
    } catch (PDOException $recusado) {
        $conflito = $handler->toResponse($recusado);
    }

    afirmarIgual(
        [409, 'cpf_conflict'],
        [$conflito?->status, $conflito?->body['error']['code'] ?? ''],
        'CPF que o banco recusou responde 409',
    );
    $casos++;
    afirmarIgual(
        ['cpf' => 'Já existe um paciente cadastrado com este CPF.'],
        $conflito?->body['error']['fields'] ?? [],
        'e aponta o campo cpf, como o 422 faria',
    );
    $casos++;
    afirmarIgual(
        'Já existe um paciente cadastrado com este CPF.',
        $conflito?->body['error']['message'] ?? '',
        'com a mesma frase da pré-checagem',
    );
    $casos++;

    // SQLSTATE 23000 é qualquer violação de integridade; só a UNIQUE de cpf
    // pode ser traduzida como cpf_conflict.
    $arquivoIntegridade = sys_get_temp_dir() . '/crud-pessoas-integridade.log';
    @unlink($arquivoIntegridade);
    $logAnteriorIntegridade = ini_set('error_log', $arquivoIntegridade);
    $outraIntegridade = $handler->toResponse(
        new PDOException('NOT NULL constraint failed: pacientes.nome', 23000),
    );
    ini_set('error_log', $logAnteriorIntegridade === false ? '' : $logAnteriorIntegridade);

    afirmarIgual(
        [409, 'integrity_conflict'],
        [$outraIntegridade->status, $outraIntegridade->body['error']['code'] ?? ''],
        '23000 que não é CPF responde 409 genérico',
    );
    $casos++;
    afirmar(
        'e não aponta o campo cpf',
        !isset($outraIntegridade->body['error']['fields']['cpf']),
    );
    $casos++;
    @unlink($arquivoIntegridade);

    $arquivoDeLog = sys_get_temp_dir() . '/crud-pessoas-erro.log';
    @unlink($arquivoDeLog);
    $logAnterior = ini_set('error_log', $arquivoDeLog);
    $interno = $handler->toResponse(new RuntimeException('senha=segredo vazou no log'));
    ini_set('error_log', $logAnterior === false ? '' : $logAnterior);

    afirmarIgual(
        [500, 'internal_error', 'Erro interno do servidor.'],
        [
            $interno->status,
            $interno->body['error']['code'] ?? '',
            $interno->body['error']['message'] ?? '',
        ],
        'erro não previsto responde 500 sem vazar a mensagem interna',
    );
    $casos++;
    afirmarContem(
        'RuntimeException',
        (string) @file_get_contents($arquivoDeLog),
        'e manda o detalhe para o log, não para o cliente',
    );
    $casos++;
    @unlink($arquivoDeLog);

    return $casos;
}

/** Etapa 4: o UNIQUE de horario_ativo nos dois bancos vira 409 horario_conflito; a FK continua genérica. */
function testeErrosDeConsulta(): int
{
    $casos = 0;
    $handler = new ErrorHandler();
    $mensagem = 'Já existe uma consulta neste horário para este médico ou paciente.';

    $doBanco = [
        'sqlite' => 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: consultas.medico_id, consultas.horario_ativo',
        'mysql' => "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '3-2026-12-08 14:30:00' for key 'consultas.uk_consultas_medico_horario_ativo'",
    ];

    foreach ($doBanco as $banco => $texto) {
        $resposta = $handler->toResponse(new PDOException($texto, 23000));
        afirmarIgual(
            [409, 'horario_conflito', $mensagem, ['data_hora' => $mensagem]],
            [$resposta->status, $resposta->body['error']['code'] ?? '', $resposta->body['error']['message'] ?? '', $resposta->body['error']['fields'] ?? []],
            "UNIQUE de horario_ativo ($banco) vira 409 horario_conflito no campo data_hora",
        );
        $casos++;
    }

    $fk = $handler->toResponse(new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 FOREIGN KEY constraint failed', 23000));
    afirmarIgual([409, 'integrity_conflict'], [$fk->status, $fk->body['error']['code'] ?? ''], 'a chave estrangeira continua integrity_conflict');
    $casos++;

    return $casos;
}
