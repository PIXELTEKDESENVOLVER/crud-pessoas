<?php

declare(strict_types=1);

use App\Domain\Medico;
use App\Repository\ConsultaRepository;
use App\Repository\MedicoRepository;
use App\Repository\PacienteRepository;
use App\Repository\PainelRepository;

/**
 * O contrato de PainelRepository: as agregações do painel em SQL portátil.
 * Roda no SQLite em memória (unidade.php) e no MySQL (unidadeMysql.php).
 * O repositório não valida a grade (Horario só confere o formato), então as
 * bordas dos intervalos usam 00:00 e 23:30.
 */
function contratoPainel(
    PainelRepository $painel,
    ConsultaRepository $consultas,
    PacienteRepository $pacientes,
    MedicoRepository $medicos,
    string $onde,
): int {
    $casos = 0;
    $dia = ['2026-12-07 00:00:00', '2026-12-08 00:00:00'];
    $mes = ['2026-12-01 00:00:00', '2027-01-01 00:00:00'];
    $zerado = ['agendada' => 0, 'confirmada' => 0, 'realizada' => 0, 'cancelada' => 0, 'faltou' => 0];

    afirmarIgual($zerado, $painel->statusEntre(...$dia), "[$onde] banco vazio: todos os status com 0");
    afirmarIgual([], $painel->especialidadesEntre(...$mes), "[$onde] banco vazio: nenhuma especialidade");
    afirmarIgual(0, $painel->totalPacientes(), "[$onde] banco vazio: nenhum paciente");
    $casos += 3;

    $ana = (int) $pacientes->criar(pacienteDeTeste(null, 'Ana Lima', '52998224725'))->id();
    $beto = (int) $pacientes->criar(pacienteDeTeste(null, 'Beto Souza', '11144477735'))->id();
    $cardio = (int) $medicos->criar(new Medico(null, 'Carla Dias', '123456', 'SP', 'Cardiologia', true))->id();
    $pedi = (int) $medicos->criar(new Medico(null, 'Davi Melo', '654321', 'RJ', 'Pediatria', true))->id();
    $derma = (int) $medicos->criar(new Medico(null, 'Elisa Reis', '112233', 'MG', 'Dermatologia', true))->id();

    $marcadas = [
        [$ana, $cardio, '2026-12-07 08:00', 'realizada'],
        [$beto, $pedi, '2026-12-07 09:00', 'faltou'],
        [$ana, $cardio, '2026-12-07 11:00', 'confirmada'],
        [$beto, $cardio, '2026-12-07 14:00', 'cancelada'],
        [$ana, $pedi, '2026-12-07 15:00', 'agendada'],
        [$beto, $cardio, '2026-12-08 00:00', 'agendada'],   // fora do dia, dentro do mês
        [$ana, $pedi, '2026-12-01 00:00', 'realizada'],     // primeiro instante do mês
        [$beto, $cardio, '2026-11-30 23:30', 'faltou'],     // fora do mês
        [$ana, $pedi, '2027-01-01 00:00', 'agendada'],      // fora do mês
        [$beto, $pedi, '2026-12-20 10:00', 'agendada'],
        [$ana, $derma, '2026-12-21 10:00', 'agendada'],
        [$ana, $derma, '2026-12-22 10:00', 'agendada'],
        [$ana, $derma, '2026-12-23 10:00', 'agendada'],
    ];

    foreach ($marcadas as [$paciente, $medico, $dataHora, $status]) {
        $consultas->criar(consultaDeTeste($paciente, $medico, $dataHora, $status));
    }

    $doDia = $painel->statusEntre(...$dia);
    afirmarIgual(
        ['agendada' => 1, 'confirmada' => 1, 'realizada' => 1, 'cancelada' => 1, 'faltou' => 1],
        $doDia,
        "[$onde] status do dia (00:00 do dia seguinte fica fora)",
    );
    $doMes = $painel->statusEntre(...$mes);
    afirmarIgual(
        ['agendada' => 6, 'confirmada' => 1, 'realizada' => 2, 'cancelada' => 1, 'faltou' => 1],
        $doMes,
        "[$onde] status do mês (01/12 00:00 dentro; 30/11 e 01/01 fora)",
    );
    $casos += 2;

    $especialidades = $painel->especialidadesEntre(...$mes);
    afirmarIgual(
        [['Pediatria', 4], ['Cardiologia', 3], ['Dermatologia', 3]],
        array_map(null, array_keys($especialidades), array_values($especialidades)),
        "[$onde] por especialidade no mês: sem canceladas, maior primeiro, empate por nome",
    );
    afirmarIgual(2, $painel->totalPacientes(), "[$onde] total de pacientes");
    $casos += 2;

    $todos = array_merge(array_values($doDia), array_values($doMes), array_values($especialidades), [$painel->totalPacientes()]);
    afirmar("[$onde] todos os números são int", array_filter($todos, 'is_int') === $todos);
    $casos++;

    return $casos;
}
