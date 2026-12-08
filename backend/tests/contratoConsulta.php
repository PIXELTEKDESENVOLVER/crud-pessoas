<?php

declare(strict_types=1);

use App\Domain\Consulta;
use App\Domain\ConsultaListada;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\Medico;
use App\Repository\ConsultaRepository;
use App\Repository\ConsultasDoMedico;
use App\Repository\ConsultasDoPaciente;
use App\Repository\MedicoRepository;
use App\Repository\PacienteRepository;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

/**
 * O contrato de ConsultaRepository (e das contagens que médico e paciente usam):
 * roda no SQLite em memória e no dublê (unidade.php) e no MySQL (unidadeMysql.php).
 * O relógio é o de teste: segunda, 07/12/2026, 10:00.
 */
function consultaDeTeste(int $pacienteId, int $medicoId, string $dataHora, string $status = 'agendada', string $observacao = ''): Consulta
{
    return new Consulta(null, $pacienteId, $medicoId, Horario::de($dataHora) ?? throw new LogicException("horário inválido: $dataHora"), $status, $observacao);
}

/** @param ConsultaListada[] $lista @return list<int> */
function idsDe(array $lista): array
{
    return array_map(static fn (ConsultaListada $c): int => (int) $c->consulta->id(), $lista);
}

function afirmarRecusaUnica(callable $acao, string $descricao): void
{
    $erro = capturar($acao);
    afirmar(
        $descricao,
        $erro instanceof PDOException && (string) $erro->getCode() === '23000' && str_contains($erro->getMessage(), 'horario_ativo'),
        'recebi ' . ($erro instanceof Throwable ? $erro->getMessage() : get_debug_type($erro)),
    );
}

function contratoConsulta(
    ConsultaRepository&ConsultasDoMedico&ConsultasDoPaciente $repositorio,
    PacienteRepository $pacientes,
    MedicoRepository $medicos,
    string $onde,
    RelogioFixo $relogio,
): int {
    $casos = 0;

    $ana = (int) $pacientes->criar(pacienteDeTeste(null, 'Ana Lima', '52998224725'))->id();
    $beto = (int) $pacientes->criar(pacienteDeTeste(null, 'Beto Souza', '11144477735'))->id();
    $carla = (int) $medicos->criar(new Medico(null, 'Carla Dias', '123456', 'SP', 'Cardiologia', true))->id();
    $davi = (int) $medicos->criar(new Medico(null, 'Davi Melo', '654321', 'RJ', 'Pediatria', true))->id();

    afirmarIgual([], $repositorio->listar(new FiltroConsultas()), "[$onde] a coleção começa vazia");
    $casos++;

    $primeira = $repositorio->criar(consultaDeTeste($ana, $carla, '2026-12-08 14:30', 'agendada', 'retorno'));
    afirmar("[$onde] criar devolve o id", $primeira->id() !== null);
    afirmarIgual(
        ['2026-12-08 14:30:00', 'agendada', 'retorno', RelogioDoSistema::carimboUtc($relogio->agora())],
        [$primeira->dataHora()->valor(), $primeira->status(), $primeira->observacao(), $primeira->criadoEm()],
        "[$onde] criar devolve data_hora, status, observação e criado_em do relógio",
    );
    $casos += 2;

    $detalhe = $repositorio->detalhar((int) $primeira->id());
    afirmarIgual(
        ['Ana Lima', 'Carla Dias', 'Cardiologia', '2026-12-08 14:30:00', $ana, $carla],
        [$detalhe?->pacienteNome, $detalhe?->medicoNome, $detalhe?->medicoEspecialidade, $detalhe?->consulta->dataHora()->valor(), $detalhe?->consulta->pacienteId(), $detalhe?->consulta->medicoId()],
        "[$onde] detalhar traz os nomes e a especialidade",
    );
    afirmarIgual(null, $repositorio->detalhar(9999), "[$onde] detalhar inexistente é null");
    afirmarIgual('2026-12-08 14:30:00', $repositorio->buscar((int) $primeira->id())?->dataHora()->valor(), "[$onde] buscar acha pelo id");
    afirmarIgual(null, $repositorio->buscar(9999), "[$onde] buscar inexistente é null");
    $casos += 4;

    $cedo = $repositorio->criar(consultaDeTeste($beto, $davi, '2026-12-08 07:00'));
    $meiaNoite = $repositorio->criar(consultaDeTeste($beto, $carla, '2026-12-09 00:00', 'confirmada'));
    $mesmaHora = $repositorio->criar(consultaDeTeste($beto, $carla, '2026-12-08 14:00'));

    afirmarIgual(
        [(int) $cedo->id(), (int) $mesmaHora->id(), (int) $primeira->id(), (int) $meiaNoite->id()],
        idsDe($repositorio->listar(new FiltroConsultas())),
        "[$onde] listar ordena por data_hora",
    );
    afirmarIgual(
        [(int) $cedo->id(), (int) $mesmaHora->id(), (int) $primeira->id()],
        idsDe($repositorio->listar(new FiltroConsultas(data: '2026-12-08'))),
        "[$onde] filtro de data inclui 00:00 e exclui 00:00 do dia seguinte",
    );
    afirmarIgual([(int) $meiaNoite->id()], idsDe($repositorio->listar(new FiltroConsultas(data: '2026-12-09'))), "[$onde] meia-noite é do próprio dia");
    afirmarIgual([(int) $cedo->id()], idsDe($repositorio->listar(new FiltroConsultas(medicoId: $davi))), "[$onde] filtro de médico");
    afirmarIgual([(int) $primeira->id()], idsDe($repositorio->listar(new FiltroConsultas(pacienteId: $ana))), "[$onde] filtro de paciente");
    afirmarIgual([(int) $meiaNoite->id()], idsDe($repositorio->listar(new FiltroConsultas(status: 'confirmada'))), "[$onde] filtro de status");
    afirmarIgual(
        [(int) $mesmaHora->id()],
        idsDe($repositorio->listar(new FiltroConsultas(data: '2026-12-08', medicoId: $carla, pacienteId: $beto, status: 'agendada'))),
        "[$onde] filtros combinados",
    );
    $casos += 7;

    $hora = Horario::de('2026-12-08 14:30');
    afirmar("[$onde] médico ocupado numa vaga ativa", $repositorio->medicoOcupado($carla, $hora));
    afirmar("[$onde] paciente ocupado numa vaga ativa", $repositorio->pacienteOcupado($ana, $hora));
    afirmar("[$onde] outro médico livre", !$repositorio->medicoOcupado($davi, $hora));
    afirmar("[$onde] outro paciente livre", !$repositorio->pacienteOcupado($beto, $hora));
    $casos += 4;

    afirmarRecusaUnica(
        static fn () => $repositorio->criar(consultaDeTeste($beto, $carla, '2026-12-08 14:30')),
        "[$onde] o mesmo médico no mesmo horário é recusado pelo UNIQUE",
    );
    afirmarRecusaUnica(
        static fn () => $repositorio->criar(consultaDeTeste($ana, $davi, '2026-12-08 14:30')),
        "[$onde] o mesmo paciente no mesmo horário é recusado pelo UNIQUE",
    );
    $casos += 2;

    afirmar("[$onde] mudarStatus com o status esperado muda", $repositorio->mudarStatus((int) $primeira->id(), 'agendada', 'confirmada'));
    afirmarIgual('confirmada', $repositorio->buscar((int) $primeira->id())?->status(), "[$onde] o status novo fica gravado");
    afirmar("[$onde] repetir a mesma troca não muda nada (alguém já mudou)", !$repositorio->mudarStatus((int) $primeira->id(), 'agendada', 'confirmada'));
    afirmar("[$onde] mudarStatus de id inexistente devolve false", !$repositorio->mudarStatus(9999, 'agendada', 'cancelada'));
    $casos += 4;

    afirmar("[$onde] cancelar devolve true", $repositorio->mudarStatus((int) $primeira->id(), 'confirmada', 'cancelada'));
    afirmar("[$onde] depois de cancelar, o médico fica livre", !$repositorio->medicoOcupado($carla, $hora));
    afirmar("[$onde] depois de cancelar, o paciente fica livre", !$repositorio->pacienteOcupado($ana, $hora));
    $remarcada = $repositorio->criar(consultaDeTeste($beto, $carla, '2026-12-08 14:30'));
    afirmar("[$onde] a vaga cancelada grava de novo", $remarcada->id() !== null);
    afirmar("[$onde] cancelar a nova também", $repositorio->mudarStatus((int) $remarcada->id(), 'agendada', 'cancelada'));
    $canceladaDireto = $repositorio->criar(consultaDeTeste($ana, $carla, '2026-12-08 14:30', 'cancelada'));
    afirmar("[$onde] três canceladas no mesmo horário convivem (NULL repete no UNIQUE)", $canceladaDireto->id() !== null);
    $casos += 6;

    // Contagens: o relógio está em 07/12/2026 10:00.
    $repositorio->criar(consultaDeTeste($ana, $davi, '2026-12-07 09:30', 'realizada'));
    $repositorio->criar(consultaDeTeste($ana, $davi, '2026-12-07 09:00', 'agendada'));  // passada: não é pendente
    $repositorio->criar(consultaDeTeste($ana, $davi, '2026-12-07 10:00', 'confirmada')); // agora: pendente
    $repositorio->criar(consultaDeTeste($ana, $davi, '2026-12-10 10:00', 'cancelada'));

    afirmarIgual(5, $repositorio->contarTodas($davi), "[$onde] contarTodas conta todos os status");
    afirmarIgual(2, $repositorio->contarPendentes($davi), "[$onde] pendentes: agendada ou confirmada com data_hora >= agora");
    afirmarIgual(6, $repositorio->contarDoPaciente($ana), "[$onde] contarDoPaciente conta todos os status");
    afirmarIgual(0, $repositorio->contarTodas(9999), "[$onde] médico sem consultas conta 0");
    $casos += 4;

    // A RESTRICT do banco: só onde há banco.
    if ($onde !== 'memória') {
        foreach ([[$pacientes, $ana, 'paciente'], [$medicos, $carla, 'médico']] as [$dono, $id, $quem]) {
            $erro = capturar(static fn () => $dono->remover($id));
            afirmar(
                "[$onde] remover $quem com consultas é recusado pela chave estrangeira",
                $erro instanceof PDOException && (string) $erro->getCode() === '23000',
                'recebi ' . ($erro instanceof Throwable ? $erro->getMessage() : get_debug_type($erro)),
            );
            $casos++;
        }
    }

    return $casos;
}
