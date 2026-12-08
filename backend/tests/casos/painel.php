<?php

declare(strict_types=1);

/**
 * GET /painel visto de fora, com o relógio da API de teste em segunda,
 * 07/12/2026, 10:00. O banco temporário é o mesmo dos outros casos, que também
 * marcam consultas hoje: por isso o teste compara o painel antes e depois do
 * que ele mesmo cria (diferença), em vez de números absolutos.
 */

/** @return array<string, mixed> */
function lerPainel(): array
{
    return corpo(api('GET', '/painel'))['data'] ?? [];
}

/** @param array<string, mixed> $painel @return array<string, int> especialidade ⇒ total */
function especialidadesDoPainel(array $painel): array
{
    return array_column($painel['por_especialidade'] ?? [], 'total', 'especialidade');
}

function testePainelHttp(): int
{
    $casos = 0;

    $resposta = api('GET', '/painel');
    afirmarIgual(200, $resposta['status'], 'GET /painel responde 200');
    afirmarIgual(
        ['consultas_hoje', 'aguardando', 'realizadas_hoje', 'taxa_faltas_mes', 'total_pacientes', 'agenda_hoje', 'por_especialidade'],
        array_keys(corpo($resposta)['data'] ?? []),
        'com as sete chaves de 5.3',
    );
    $casos += 2;

    $antes = lerPainel();

    $paciente = cadastrar(paciente());
    $cardio = cadastrarMedico(medico());
    $derma = cadastrarMedico(medico(['nome' => 'Elisa Reis', 'especialidade' => 'Dermatologia']));

    $realizada = (int) (corpo(marcar($paciente, $cardio, '2026-12-07 10:00'))['data']['id'] ?? 0);
    mudarStatus($realizada, 'confirmada');
    mudarStatus($realizada, 'realizada');
    $aguardando = (int) (corpo(marcar($paciente, $derma, '2026-12-07 16:00'))['data']['id'] ?? 0);
    mudarStatus($aguardando, 'confirmada');
    $cancelada = (int) (corpo(marcar($paciente, $cardio, '2026-12-07 17:00'))['data']['id'] ?? 0);
    mudarStatus($cancelada, 'cancelada');

    $depois = lerPainel();

    afirmarIgual(
        ['total_pacientes' => 1, 'consultas_hoje' => 2, 'aguardando' => 1, 'realizadas_hoje' => 1],
        [
            'total_pacientes' => $depois['total_pacientes'] - $antes['total_pacientes'],
            'consultas_hoje' => $depois['consultas_hoje'] - $antes['consultas_hoje'],
            'aguardando' => $depois['aguardando'] - $antes['aguardando'],
            'realizadas_hoje' => $depois['realizadas_hoje'] - $antes['realizadas_hoje'],
        ],
        'diferenças: +1 paciente, +2 consultas hoje (a cancelada não conta), +1 aguardando, +1 realizada',
    );
    $casos++;

    $daAgenda = array_values(array_filter(
        array_column($depois['agenda_hoje'], 'id'),
        static fn (int $id): bool => in_array($id, [$realizada, $aguardando, $cancelada], true),
    ));
    afirmarIgual([$realizada, $aguardando, $cancelada], $daAgenda, 'agenda de hoje com as três, por hora, a cancelada inclusive');
    $horas = array_column($depois['agenda_hoje'], 'data_hora');
    $ordenadas = $horas;
    sort($ordenadas);
    afirmarIgual($ordenadas, $horas, 'agenda de hoje inteira em ordem de hora');
    $casos += 2;

    $porAntes = especialidadesDoPainel($antes);
    $porDepois = especialidadesDoPainel($depois);
    afirmarIgual(
        ['Cardiologia' => 1, 'Dermatologia' => 1],
        [
            'Cardiologia' => $porDepois['Cardiologia'] - ($porAntes['Cardiologia'] ?? 0),
            'Dermatologia' => $porDepois['Dermatologia'] - ($porAntes['Dermatologia'] ?? 0),
        ],
        'por especialidade: +1 cardiologia (a cancelada não conta) e +1 dermatologia',
    );
    $taxa = $depois['taxa_faltas_mes'];
    afirmar('taxa de faltas é um número entre 0 e 1', (is_float($taxa) || is_int($taxa)) && $taxa >= 0 && $taxa <= 1, 'recebi ' . var_export($taxa, true));
    $casos += 2;

    return $casos;
}
