<?php

declare(strict_types=1);

use App\Domain\Medico;
use App\Domain\Painel;
use App\Repository\PainelRepository;
use App\Repository\PdoMedicoRepository;
use App\Service\PainelService;

/**
 * Dublê do PainelRepository: devolve contagens fixas e anota os intervalos que
 * o serviço pediu, para conferir "hoje" e "o mês" sem banco.
 */
final class PainelRepositoryFalso implements PainelRepository
{
    /** @var list<array{0: string, 1: string}> */
    public array $pedidosDeStatus = [];

    /** @var list<array{0: string, 1: string}> */
    public array $pedidosDeEspecialidade = [];

    /**
     * @param array<string, int> $dia
     * @param array<string, int> $mes
     * @param array<string, int> $especialidades
     */
    public function __construct(
        private readonly array $dia = [],
        private readonly array $mes = [],
        private readonly array $especialidades = [],
        private readonly int $pacientes = 0,
    ) {
    }

    public function statusEntre(string $inicio, string $fim): array
    {
        $this->pedidosDeStatus[] = [$inicio, $fim];
        $contagens = count($this->pedidosDeStatus) === 1 ? $this->dia : $this->mes;

        return $contagens + ['agendada' => 0, 'confirmada' => 0, 'realizada' => 0, 'cancelada' => 0, 'faltou' => 0];
    }

    public function especialidadesEntre(string $inicio, string $fim): array
    {
        $this->pedidosDeEspecialidade[] = [$inicio, $fim];

        return $this->especialidades;
    }

    public function totalPacientes(): int
    {
        return $this->pacientes;
    }
}

/** O serviço com um dublê de painel e consultas em memória (vazias, salvo se preenchidas). */
function painelCom(PainelRepositoryFalso $falso, string $agora = '2026-12-07 10:00', ?ConsultaRepositoryEmMemoria $consultas = null): Painel
{
    $relogio = relogioAs($agora);
    $consultas ??= new ConsultaRepositoryEmMemoria($relogio, new PacienteRepositoryEmMemoria($relogio), new PdoMedicoRepository(bancoEmMemoria(), $relogio));

    return (new PainelService($falso, $consultas, $relogio))->resumo();
}

function testePainel(): int
{
    $casos = 0;

    $falso = new PainelRepositoryFalso(
        ['agendada' => 2, 'confirmada' => 3, 'realizada' => 4, 'cancelada' => 5, 'faltou' => 1],
        ['realizada' => 2, 'faltou' => 1],
        ['Pediatria' => 4, 'Cardiologia' => 3],
        40,
    );
    $painel = painelCom($falso);

    afirmarIgual(
        [['2026-12-07 00:00:00', '2026-12-08 00:00:00'], ['2026-12-01 00:00:00', '2027-01-01 00:00:00']],
        $falso->pedidosDeStatus,
        'status pedidos para hoje e para o mês do calendário',
    );
    afirmarIgual([['2026-12-01 00:00:00', '2027-01-01 00:00:00']], $falso->pedidosDeEspecialidade, 'especialidades pedidas para o mês');
    afirmarIgual([10, 3, 4], [$painel->consultasHoje, $painel->aguardando, $painel->realizadasHoje], 'hoje: total sem canceladas, confirmadas e realizadas');
    afirmarIgual(0.3333, $painel->taxaFaltasMes, 'taxa: 1 falta ÷ (2 realizadas + 1 falta), 4 casas');
    afirmarIgual([40, ['Pediatria' => 4, 'Cardiologia' => 3]], [$painel->totalPacientes, $painel->porEspecialidade], 'pacientes e especialidades como vieram');
    $casos += 5;

    afirmarIgual(0.0, painelCom(new PainelRepositoryFalso([], ['realizada' => 3]))->taxaFaltasMes, 'só realizadas: taxa 0');
    afirmarIgual(null, painelCom(new PainelRepositoryFalso([], ['agendada' => 5]))->taxaFaltasMes, 'sem realizadas nem faltas: taxa null');
    $casos += 2;

    $virada = new PainelRepositoryFalso();
    painelCom($virada, '2026-12-31 23:30');
    afirmarIgual(
        [['2026-12-31 00:00:00', '2027-01-01 00:00:00'], ['2026-12-01 00:00:00', '2027-01-01 00:00:00']],
        $virada->pedidosDeStatus,
        'em 31/12 às 23:30: o dia e o mês terminam em 01/01/2027',
    );
    $casos++;

    $relogio = relogioAs('2026-12-07 10:00');
    $pacientes = new PacienteRepositoryEmMemoria($relogio);
    $medicos = new PdoMedicoRepository(bancoEmMemoria(), $relogio);
    $consultas = new ConsultaRepositoryEmMemoria($relogio, $pacientes, $medicos);
    $ana = (int) $pacientes->criar(pacienteDeTeste(null, 'Ana Lima', '52998224725'))->id();
    $carla = (int) $medicos->criar(new Medico(null, 'Carla Dias', '123456', 'SP', 'Cardiologia', true))->id();
    $tarde = (int) $consultas->criar(consultaDeTeste($ana, $carla, '2026-12-07 16:00'))->id();
    $cancelada = (int) $consultas->criar(consultaDeTeste($ana, $carla, '2026-12-07 08:00', 'cancelada'))->id();
    $consultas->criar(consultaDeTeste($ana, $carla, '2026-12-08 09:00'));
    $manha = (int) $consultas->criar(consultaDeTeste($ana, $carla, '2026-12-07 09:00'))->id();

    afirmarIgual(
        [$cancelada, $manha, $tarde],
        idsDe(painelCom(new PainelRepositoryFalso(), '2026-12-07 10:00', $consultas)->agendaHoje),
        'agenda de hoje por hora, com a cancelada e sem a de amanhã',
    );
    $casos++;

    return $casos;
}
