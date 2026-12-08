<?php

declare(strict_types=1);

/**
 * /consultas vistos de fora. A API de teste tem o relógio parado em
 * segunda, 07/12/2026, 10:00 (RELOGIO_FIXO). Cada teste cria o seu paciente e o
 * seu médico, então os horários fixos não colidem entre testes. Consultas não
 * se apagam (não há DELETE): ficam no banco temporário, que some no fim.
 */

/** @return array{0: int, 1: int} paciente e médico novos */
function pacienteEMedico(): array
{
    $paciente = cadastrar(paciente());
    $medico = (int) (corpo(api('POST', '/medicos', medico()))['data']['id'] ?? 0);

    return [$paciente, $medico];
}

/**
 * @param array<string, mixed> $troca
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function marcar(int $paciente, int $medico, string $dataHora, array $troca = []): array
{
    return api('POST', '/consultas', $troca + ['paciente_id' => $paciente, 'medico_id' => $medico, 'data_hora' => $dataHora]);
}

/** @return array{status: int, corpo: string, cabecalhos: array<string, string>} */
function mudarStatus(int $id, string $status): array
{
    return api('PATCH', "/consultas/$id/status", ['status' => $status]);
}

function testeConsultas(): int
{
    [$paciente, $medico] = pacienteEMedico();

    $criada = marcar($paciente, $medico, '2026-12-07 14:00', ['observacao' => 'retorno']);
    $consulta = corpo($criada)['data'] ?? [];
    $id = (int) ($consulta['id'] ?? 0);

    afirmarIgual(201, $criada['status'], 'marcar responde 201');
    afirmarIgual('/consultas/' . $id, $criada['cabecalhos']['location'] ?? '', 'com Location');
    afirmarIgual(
        ['2026-12-07 14:00:00', 'agendada', 'retorno', $paciente, 'Maria da Silva', $medico, 'Carlos Pereira', 'Cardiologia'],
        [
            $consulta['data_hora'] ?? '', $consulta['status'] ?? '', $consulta['observacao'] ?? '',
            $consulta['paciente']['id'] ?? 0, $consulta['paciente']['nome'] ?? '',
            $consulta['medico']['id'] ?? 0, $consulta['medico']['nome'] ?? '', $consulta['medico']['especialidade'] ?? '',
        ],
        'devolve data_hora, status, paciente {id, nome} e medico {id, nome, especialidade}',
    );
    afirmar('com criado_em', is_string($consulta['criado_em'] ?? null));

    afirmarIgual($consulta, corpo(api('GET', '/consultas/' . $id))['data'] ?? [], 'buscar devolve a mesma consulta');

    $doDia = corpo(api('GET', "/consultas?data=2026-12-07&medico_id=$medico"))['data'] ?? [];
    afirmarIgual([$id], array_column($doDia, 'id'), 'filtro por dia e médico');
    $doPaciente = corpo(api('GET', "/consultas?paciente_id=$paciente"))['data'] ?? [];
    afirmarIgual([$paciente], array_values(array_unique(array_column(array_column($doPaciente, 'paciente'), 'id'))), 'histórico só do paciente');

    $repetida = marcar($paciente, $medico, '2026-12-07 14:00');
    afirmarIgual(
        [422, 'O médico já tem uma consulta neste horário.'],
        [$repetida['status'], corpo($repetida)['error']['fields']['data_hora'] ?? ''],
        'marcar de novo no mesmo horário dá 422 no campo data_hora',
    );

    afirmarIgual(200, mudarStatus($id, 'confirmada')['status'], 'confirmar no dia responde 200');
    $cedo = mudarStatus($id, 'realizada');
    afirmarIgual(
        [422, 'Só é possível concluir a partir do horário da consulta.'],
        [$cedo['status'], corpo($cedo)['error']['fields']['status'] ?? ''],
        'concluir antes das 14:00 dá 422',
    );
    $cancelada = mudarStatus($id, 'cancelada');
    afirmarIgual([200, 'cancelada'], [$cancelada['status'], corpo($cancelada)['data']['status'] ?? ''], 'cancelar responde 200');
    afirmarIgual(422, mudarStatus($id, 'cancelada')['status'], 'cancelar de novo dá 422 (cancelada é final)');
    afirmarIgual(201, marcar($paciente, $medico, '2026-12-07 14:00')['status'], 'a vaga cancelada marca de novo');

    return 13;
}

function testeConsultaInvalida(): int
{
    [$paciente, $medico] = pacienteEMedico();

    $vazia = api('POST', '/consultas', []);
    afirmarIgual(
        [422, ['data_hora', 'medico_id', 'paciente_id']],
        [$vazia['status'], (static function (array $k): array { sort($k); return $k; })(array_keys(corpo($vazia)['error']['fields'] ?? []))],
        'POST vazio dá 422 nos três campos',
    );

    $domingo = marcar($paciente, $medico, '2026-12-13 10:00');
    afirmarIgual(
        [422, 'A clínica não atende aos domingos.'],
        [$domingo['status'], corpo($domingo)['error']['fields']['data_hora'] ?? ''],
        'domingo dá 422',
    );

    $inativo = (int) (corpo(api('POST', '/medicos', medico(['ativo' => false])))['data']['id'] ?? 0);
    $comInativo = marcar($paciente, $inativo, '2026-12-08 10:00');
    afirmarIgual(
        [422, 'Este médico está inativo e não recebe consultas novas.'],
        [$comInativo['status'], corpo($comInativo)['error']['fields']['medico_id'] ?? ''],
        'médico inativo dá 422',
    );

    $ausente = api('PATCH', '/consultas/999999/status', ['status' => 'cancelada']);
    afirmarIgual([404, 'not_found'], [$ausente['status'], corpo($ausente)['error']['code'] ?? ''], 'PATCH de consulta inexistente dá 404');
    afirmarIgual(404, api('GET', '/consultas/999999')['status'], 'GET de consulta inexistente dá 404');

    $dataRuim = api('GET', '/consultas?data=07-12-2026');
    afirmarIgual(
        [422, 'Informe a data no formato AAAA-MM-DD.'],
        [$dataRuim['status'], corpo($dataRuim)['error']['fields']['data'] ?? ''],
        'filtro de data inválido dá 422',
    );

    return 6;
}

function testeExclusoesComConsultas(): int
{
    [$paciente, $medico] = pacienteEMedico();
    marcar($paciente, $medico, '2026-12-09 10:00');

    $semPaciente = api('DELETE', '/pacientes/' . $paciente);
    afirmarIgual(
        [409, 'paciente_com_consultas'],
        [$semPaciente['status'], corpo($semPaciente)['error']['code'] ?? ''],
        'excluir paciente com consulta dá 409 paciente_com_consultas',
    );

    $semMedico = api('DELETE', '/medicos/' . $medico);
    afirmarIgual(
        [409, 'medico_com_consultas'],
        [$semMedico['status'], corpo($semMedico)['error']['code'] ?? ''],
        'excluir médico com consulta dá 409 medico_com_consultas',
    );

    $dados = corpo(api('GET', '/medicos/' . $medico))['data'] ?? [];
    unset($dados['id'], $dados['criado_em']);
    $desativar = api('PUT', '/medicos/' . $medico, ['ativo' => false] + $dados);
    afirmarIgual(
        [409, 'medico_com_consultas_pendentes', ['pendentes' => 1]],
        [$desativar['status'], corpo($desativar)['error']['code'] ?? '', corpo($desativar)['error']['details'] ?? []],
        'desativar com consulta futura agendada dá 409 com a quantidade',
    );

    return 3;
}
