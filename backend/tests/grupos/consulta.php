<?php

declare(strict_types=1);

use App\Domain\ConsultaValidator;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\StatusConsulta;
use App\Exception\ValidationException;

/**
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function dadosConsultaValidos(array $troca = []): array
{
    return $troca + ['paciente_id' => 1, 'medico_id' => 2, 'data_hora' => '2026-12-08 14:30'];
}

/** Um momento no fuso da clínica, para as regras de tempo. */
function momentoDaClinica(string $texto): DateTimeImmutable
{
    return new DateTimeImmutable($texto, new DateTimeZone(App\Tempo\RelogioDoSistema::FUSO));
}

function testeHorario(): int
{
    $casos = 0;

    afirmarIgual('2026-12-08 14:30:00', Horario::de('2026-12-08 14:30')?->valor(), 'HH:MM vira HH:MM:00');
    afirmarIgual('2026-12-08 14:30:00', Horario::de('2026-12-08 14:30:00')?->valor(), 'aceita os segundos 00');
    afirmarIgual(null, Horario::de('2026-12-08 14:30:15'), 'segundos diferentes de 00 são recusados');
    afirmarIgual(null, Horario::de('2026-02-30 10:00'), '30 de fevereiro não vira 2 de março');
    afirmarIgual(null, Horario::de('08/12/2026 14:30'), 'formato brasileiro é recusado');
    afirmarIgual(null, Horario::de('2026-12-08 25:00'), 'hora 25 é recusada');
    afirmarIgual('2026-12-08', Horario::de('2026-12-08 14:30')?->data(), 'data() é o dia');
    $momento = Horario::de('2026-12-08 14:30')?->momento();
    afirmarIgual(
        ['2026-12-08 14:30:00', 'America/Sao_Paulo'],
        [$momento?->format('Y-m-d H:i:s'), $momento?->getTimezone()->getName()],
        'momento() no fuso da clínica',
    );
    $casos += 8;

    return $casos;
}

function testeStatusConsulta(): int
{
    $casos = 0;

    afirmarIgual(['agendada', 'confirmada', 'realizada', 'cancelada', 'faltou'], StatusConsulta::TODOS, 'os 5 status, nesta ordem');
    afirmar('valido aceita faltou', StatusConsulta::valido('faltou'));
    afirmar('valido recusa feita', !StatusConsulta::valido('feita'));
    $casos += 3;

    $permitidos = [['agendada', 'confirmada'], ['agendada', 'cancelada'], ['agendada', 'faltou'], ['confirmada', 'realizada'], ['confirmada', 'cancelada']];

    foreach ($permitidos as [$de, $para]) {
        afirmar("$de → $para é permitido", StatusConsulta::podeIr($de, $para));
        $casos++;
    }

    $recusados = [['agendada', 'realizada'], ['cancelada', 'agendada'], ['agendada', 'agendada'], ['realizada', 'cancelada'], ['faltou', 'confirmada'], ['confirmada', 'faltou']];

    foreach ($recusados as [$de, $para]) {
        afirmar("$de → $para é recusado", !StatusConsulta::podeIr($de, $para));
        $casos++;
    }

    $agora = relogioDeTeste()->agora(); // segunda, 07/12/2026, 10:00
    $hoje14 = Horario::de('2026-12-07 14:00');
    $hoje0930 = Horario::de('2026-12-07 09:30');
    $amanha = Horario::de('2026-12-08 10:00');

    afirmarIgual('Só é possível confirmar a chegada no dia da consulta.', StatusConsulta::bloqueioDeTempo('confirmada', $amanha, $agora), 'confirmar amanhã é bloqueado');
    afirmarIgual(null, StatusConsulta::bloqueioDeTempo('confirmada', $hoje14, $agora), 'confirmar hoje, antes do horário, passa');
    afirmarIgual('Só é possível registrar a falta a partir do horário da consulta.', StatusConsulta::bloqueioDeTempo('faltou', $hoje14, $agora), 'faltou antes do horário é bloqueado');
    afirmarIgual('Só é possível concluir a partir do horário da consulta.', StatusConsulta::bloqueioDeTempo('realizada', $hoje14, $agora), 'concluir antes do horário é bloqueado');
    afirmarIgual(null, StatusConsulta::bloqueioDeTempo('faltou', $hoje0930, $agora), 'faltou depois do horário passa');
    afirmarIgual(null, StatusConsulta::bloqueioDeTempo('realizada', $hoje0930, $agora), 'concluir depois do horário passa');
    afirmarIgual(null, StatusConsulta::bloqueioDeTempo('realizada', Horario::de('2026-12-07 10:00'), $agora), 'concluir no minuto exato passa');
    afirmarIgual(null, StatusConsulta::bloqueioDeTempo('cancelada', $amanha, $agora), 'cancelar não tem regra de tempo');
    $casos += 8;

    return $casos;
}

function testeValidacaoConsulta(): int
{
    $casos = 0;
    $validador = new ConsultaValidator(relogioDeTeste()); // segunda, 07/12/2026, 10:00

    $ok = $validador->validar(dadosConsultaValidos(['paciente_id' => '3', 'observacao' => '  retorno  ']));
    afirmarIgual([], $ok->erros(), 'aceita uma consulta válida');
    afirmarIgual(3, $ok->dados()['paciente_id'], 'paciente_id "3" vira 3');
    afirmarIgual('2026-12-08 14:30:00', $ok->dados()['data_hora']->valor(), 'data_hora vira Horario');
    afirmarIgual('retorno', $ok->dados()['observacao'], 'observação com trim');
    afirmarIgual('', $validador->validar(dadosConsultaValidos())->dados()['observacao'], 'observação ausente vira vazia');
    $casos += 5;

    foreach ([0, -1, '3a', 3.5, '', null, true] as $ruim) {
        afirmarIgual(
            'Escolha um paciente.',
            $validador->validar(dadosConsultaValidos(['paciente_id' => $ruim]))->erros()['paciente_id'] ?? null,
            'paciente_id ' . var_export($ruim, true) . ' é recusado',
        );
        $casos++;
    }

    afirmarIgual('Escolha um médico.', $validador->validar(dadosConsultaValidos(['medico_id' => 'x']))->erros()['medico_id'] ?? null, 'medico_id inválido');
    $casos++;

    $porDataHora = [
        '' => 'A data e o horário são obrigatórios.',
        '08/12/2026 14:30' => 'Informe a data e o horário no formato AAAA-MM-DD HH:MM.',
        '2026-02-30 10:00' => 'Informe a data e o horário no formato AAAA-MM-DD HH:MM.',
        '2026-12-08 14:15' => 'Os horários são de 30 em 30 minutos (minuto 00 ou 30).',
        '2026-12-13 10:00' => 'A clínica não atende aos domingos.',
        '2026-12-08 06:30' => 'Atendimento das 07:00 às 18:30 (último horário).',
        '2026-12-08 19:00' => 'Atendimento das 07:00 às 18:30 (último horário).',
        '2026-12-07 09:30' => 'Não é possível marcar uma consulta no passado.',
        '2026-12-01 10:00' => 'Não é possível marcar uma consulta no passado.',
    ];

    foreach ($porDataHora as $valor => $mensagem) {
        afirmarIgual($mensagem, $validador->validar(dadosConsultaValidos(['data_hora' => $valor]))->erros()['data_hora'] ?? null, "data_hora '$valor'");
        $casos++;
    }

    foreach (['2026-12-08 07:00', '2026-12-08 18:30', '2026-12-07 10:00', '2026-12-12 08:00'] as $valor) {
        afirmarIgual([], $validador->validar(dadosConsultaValidos(['data_hora' => $valor]))->erros(), "data_hora '$valor' passa");
        $casos++;
    }

    afirmarIgual(
        'A observação pode ter no máximo 500 caracteres.',
        $validador->validar(dadosConsultaValidos(['observacao' => str_repeat('é', 501)]))->erros()['observacao'] ?? null,
        'observação com 501 caracteres é recusada',
    );
    afirmarIgual([], $validador->validar(dadosConsultaValidos(['observacao' => str_repeat('é', 500)]))->erros(), '500 caracteres (não bytes) passam');
    afirmarIgual(
        'A observação deve ser um texto.',
        $validador->validar(dadosConsultaValidos(['observacao' => ['x']]))->erros()['observacao'] ?? null,
        'observação que não é texto',
    );
    $casos += 3;

    afirmarIgual(['paciente_id', 'medico_id', 'data_hora'], array_keys($validador->validar([])->erros()), 'tudo vazio: um erro por campo obrigatório');
    $casos++;

    return $casos;
}

function testeFiltroConsultas(): int
{
    $casos = 0;

    $filtro = FiltroConsultas::daQuery(['data' => '2026-12-07', 'medico_id' => '3', 'paciente_id' => '7', 'status' => 'agendada']);
    afirmarIgual(['2026-12-07', 3, 7, 'agendada'], [$filtro->data, $filtro->medicoId, $filtro->pacienteId, $filtro->status], 'filtro completo');
    $vazio = FiltroConsultas::daQuery(['data' => null, 'medico_id' => '', 'paciente_id' => null, 'status' => '']);
    afirmarIgual([null, null, null, null], [$vazio->data, $vazio->medicoId, $vazio->pacienteId, $vazio->status], 'ausentes e vazios viram null');
    $casos += 2;

    $ruins = [
        ['data' => '2026-13-01', 'data', 'Informe a data no formato AAAA-MM-DD.'],
        ['data' => '07-12-2026', 'data', 'Informe a data no formato AAAA-MM-DD.'],
        ['medico_id' => 'abc', 'medico_id', 'Informe um número de identificação válido.'],
        ['paciente_id' => '0', 'paciente_id', 'Informe um número de identificação válido.'],
        ['status' => 'feita', 'status', 'Informe um status válido: agendada, confirmada, realizada, cancelada ou faltou.'],
    ];

    foreach ($ruins as $caso) {
        [$campo, $mensagem] = [$caso[0], $caso[1]];
        unset($caso[0], $caso[1]);
        $erro = capturar(static fn () => FiltroConsultas::daQuery($caso));
        afirmarIgual(
            [$campo => $mensagem],
            $erro instanceof ValidationException ? $erro->fields() : get_debug_type($erro),
            'filtro inválido: ' . json_encode($caso),
        );
        $casos++;
    }

    return $casos;
}
