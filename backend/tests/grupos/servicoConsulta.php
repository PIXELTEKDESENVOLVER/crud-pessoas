<?php

declare(strict_types=1);

use App\Domain\Consulta;
use App\Domain\ConsultaValidator;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\Medico;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\ConsultaRepository;
use App\Repository\PdoConsultaRepository;
use App\Repository\PdoMedicoRepository;
use App\Repository\PdoPacienteRepository;
use App\Service\ConsultaService;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

/** O serviço sobre um PDO dado, com o relógio dado (dois relógios podem dividir o mesmo banco). */
function servicoConsultaSobre(PDO $pdo, Relogio $relogio, ?ConsultaRepository $consultas = null): ConsultaService
{
    return new ConsultaService(
        $consultas ?? new PdoConsultaRepository($pdo, $relogio),
        new PdoPacienteRepository($pdo, $relogio),
        new PdoMedicoRepository($pdo, $relogio),
        new ConsultaValidator($relogio),
        $relogio,
    );
}

function relogioAs(string $momento): RelogioFixo
{
    return new RelogioFixo(new DateTimeImmutable($momento, new DateTimeZone(RelogioDoSistema::FUSO)));
}

/** @return array<string, string>|string os campos do 422, ou o tipo do que veio no lugar */
function camposDoErro(callable $acao): array|string
{
    $erro = capturar($acao);

    return $erro instanceof ValidationException ? $erro->fields() : get_debug_type($erro) . ': ' . $erro->getMessage();
}

/**
 * Repositório-armadilha: delega ao PDO, mas buscar() devolve a consulta como
 * "agendada" mesmo que o banco já tenha outra coisa — é a recepcionista que
 * leu a agenda antes da colega mudar o status.
 */
final class ConsultaLidaAntes implements ConsultaRepository
{
    public function __construct(private readonly PdoConsultaRepository $real)
    {
    }

    public function criar(Consulta $consulta): Consulta
    {
        return $this->real->criar($consulta);
    }

    public function buscar(int $id): ?Consulta
    {
        $atual = $this->real->buscar($id);

        return $atual === null ? null : new Consulta($id, $atual->pacienteId(), $atual->medicoId(), $atual->dataHora(), 'agendada', $atual->observacao(), $atual->criadoEm());
    }

    public function detalhar(int $id): ?App\Domain\ConsultaListada
    {
        return $this->real->detalhar($id);
    }

    public function listar(FiltroConsultas $filtro): array
    {
        return $this->real->listar($filtro);
    }

    public function medicoOcupado(int $medicoId, Horario $horario): bool
    {
        return $this->real->medicoOcupado($medicoId, $horario);
    }

    public function pacienteOcupado(int $pacienteId, Horario $horario): bool
    {
        return $this->real->pacienteOcupado($pacienteId, $horario);
    }

    public function mudarStatus(int $id, string $esperado, string $novo): bool
    {
        return $this->real->mudarStatus($id, $esperado, $novo);
    }
}

function testeServicoConsulta(): int
{
    $casos = 0;
    $pdo = bancoEmMemoria();
    $as10 = relogioDeTeste(); // segunda, 07/12/2026, 10:00
    $servico = servicoConsultaSobre($pdo, $as10);
    $pacientes = new PdoPacienteRepository($pdo, $as10);
    $medicos = new PdoMedicoRepository($pdo, $as10);

    $ana = (int) $pacientes->criar(pacienteDeTeste(null, 'Ana Lima', '52998224725'))->id();
    $beto = (int) $pacientes->criar(pacienteDeTeste(null, 'Beto Souza', '11144477735'))->id();
    $carla = (int) $medicos->criar(new Medico(null, 'Carla Dias', '123456', 'SP', 'Cardiologia', true))->id();
    $davi = (int) $medicos->criar(new Medico(null, 'Davi Melo', '654321', 'RJ', 'Pediatria', true))->id();
    $inativa = (int) $medicos->criar(new Medico(null, 'Eva Reis', '111111', 'MG', 'Neurologia', false))->id();
    $dados = static fn (array $troca = []): array => $troca + ['paciente_id' => $ana, 'medico_id' => $carla, 'data_hora' => '2026-12-07 14:00'];

    $criada = $servico->criar($dados(['status' => 'realizada', 'observacao' => 'primeira vez']));
    afirmarIgual(
        ['agendada', 'Ana Lima', 'Carla Dias', 'Cardiologia', '2026-12-07 14:00:00', 'primeira vez'],
        [$criada->consulta->status(), $criada->pacienteNome, $criada->medicoNome, $criada->medicoEspecialidade, $criada->consulta->dataHora()->valor(), $criada->consulta->observacao()],
        'criar devolve agendada com os nomes (status do corpo é ignorado)',
    );
    $casos++;

    afirmarIgual(['paciente_id' => 'Paciente não encontrado.'], camposDoErro(static fn () => $servico->criar($dados(['paciente_id' => 999, 'data_hora' => '2026-12-08 10:00']))), 'paciente inexistente');
    afirmarIgual(['medico_id' => 'Médico não encontrado.'], camposDoErro(static fn () => $servico->criar($dados(['medico_id' => 999, 'data_hora' => '2026-12-08 10:00']))), 'médico inexistente');
    afirmarIgual(
        ['medico_id' => 'Este médico está inativo e não recebe consultas novas.'],
        camposDoErro(static fn () => $servico->criar($dados(['medico_id' => $inativa, 'data_hora' => '2026-12-08 10:00']))),
        'médico inativo',
    );
    $casos += 3;

    afirmarIgual(
        ['data_hora' => 'O médico já tem uma consulta neste horário.'],
        camposDoErro(static fn () => $servico->criar($dados(['paciente_id' => $beto]))),
        'médico ocupado no horário',
    );
    afirmarIgual(
        ['data_hora' => 'O paciente já tem uma consulta neste horário.'],
        camposDoErro(static fn () => $servico->criar($dados(['medico_id' => $davi]))),
        'paciente ocupado no horário (outro médico)',
    );
    afirmarIgual(
        ['data_hora' => 'O médico já tem uma consulta neste horário.'],
        camposDoErro(static fn () => $servico->criar($dados())),
        'os dois ocupados: vence o médico',
    );
    $casos += 3;

    $juntos = camposDoErro(static fn () => $servico->criar(['paciente_id' => 999, 'medico_id' => $carla, 'data_hora' => '2026-12-07 14:00', 'observacao' => str_repeat('x', 501)]));
    afirmarIgual(['data_hora', 'observacao', 'paciente_id'], is_array($juntos) ? (static function (array $k): array { sort($k); return $k; })(array_keys($juntos)) : $juntos, 'erros de vários campos voltam juntos');
    $casos++;

    afirmarIgual(['data_hora' => 'A clínica não atende aos domingos.'], camposDoErro(static fn () => $servico->criar($dados(['data_hora' => '2026-12-13 10:00']))), 'o validador roda no serviço');
    $casos++;

    // Status com dois relógios sobre o mesmo banco: 10:00 e 14:30.
    $id = (int) $criada->consulta->id();
    afirmarIgual(
        ['status' => 'Uma consulta "agendada" não pode passar para "realizada".'],
        camposDoErro(static fn () => $servico->mudarStatus($id, ['status' => 'realizada'])),
        'agendada não vai direto para realizada',
    );
    afirmarIgual('confirmada', $servico->mudarStatus($id, ['status' => 'confirmada'])->consulta->status(), 'às 10:00 a consulta das 14:00 confirma');
    afirmarIgual(
        ['status' => 'Só é possível concluir a partir do horário da consulta.'],
        camposDoErro(static fn () => $servico->mudarStatus($id, ['status' => 'realizada'])),
        'às 10:00 ela não conclui',
    );
    $as1430 = servicoConsultaSobre($pdo, relogioAs('2026-12-07 14:30:00'));
    afirmarIgual('realizada', $as1430->mudarStatus($id, ['status' => 'realizada'])->consulta->status(), 'às 14:30 ela conclui');
    $casos += 4;

    $amanha = $servico->criar($dados(['data_hora' => '2026-12-08 09:00']));
    afirmarIgual(
        ['status' => 'Só é possível confirmar a chegada no dia da consulta.'],
        camposDoErro(static fn () => $servico->mudarStatus((int) $amanha->consulta->id(), ['status' => 'confirmada'])),
        'a de amanhã não confirma',
    );
    afirmarIgual('cancelada', $servico->mudarStatus((int) $amanha->consulta->id(), ['status' => 'cancelada'])->consulta->status(), 'cancelar a qualquer momento');
    afirmarIgual(
        ['status' => 'Uma consulta "cancelada" não pode passar para "confirmada".'],
        camposDoErro(static fn () => $servico->mudarStatus((int) $amanha->consulta->id(), ['status' => 'confirmada'])),
        'cancelada é final',
    );
    $msgStatus = 'Informe um status válido: agendada, confirmada, realizada, cancelada ou faltou.';
    afirmarIgual(['status' => $msgStatus], camposDoErro(static fn () => $servico->mudarStatus($id, [])), 'status ausente');
    afirmarIgual(['status' => $msgStatus], camposDoErro(static fn () => $servico->mudarStatus($id, ['status' => 'feita'])), 'status desconhecido');
    afirmarIgual(['status' => $msgStatus], camposDoErro(static fn () => $servico->mudarStatus($id, ['status' => ['x']])), 'status que não é texto');
    afirmar('id inexistente dá 404', capturar(static fn () => $servico->mudarStatus(999, ['status' => 'cancelada'])) instanceof NotFoundException);
    afirmar('buscar inexistente dá 404', capturar(static fn () => $servico->buscar(999)) instanceof NotFoundException);
    $casos += 8;

    $remarcada = $servico->criar($dados(['data_hora' => '2026-12-08 09:00']));
    afirmar('depois de cancelar, a vaga marca de novo', $remarcada->consulta->id() !== null);
    $casos++;

    afirmarIgual(
        [(int) $remarcada->consulta->id()],
        array_map(static fn ($c): int => (int) $c->consulta->id(), $servico->listar(new FiltroConsultas(data: '2026-12-08', status: 'agendada'))),
        'listar repassa o filtro',
    );
    $casos++;

    // Corrida: a colega cancelou depois que esta recepcionista leu a agenda.
    $real = new PdoConsultaRepository($pdo, $as10);
    $disputada = $servico->criar($dados(['paciente_id' => $beto, 'data_hora' => '2026-12-07 16:00']));
    $real->mudarStatus((int) $disputada->consulta->id(), 'agendada', 'cancelada');
    $atrasada = servicoConsultaSobre($pdo, $as10, new ConsultaLidaAntes($real));
    $corrida = capturar(static fn () => $atrasada->mudarStatus((int) $disputada->consulta->id(), ['status' => 'confirmada']));
    afirmarIgual(
        ['status_alterado', 'A consulta foi alterada por outra pessoa. Recarregue a agenda.'],
        $corrida instanceof ConflitoException ? [$corrida->codigo(), $corrida->getMessage()] : get_debug_type($corrida),
        'troca de status com o status já mudado dá 409 status_alterado',
    );
    afirmarIgual('cancelada', $real->buscar((int) $disputada->consulta->id())?->status(), 'e o banco continua com a mudança da colega');
    $casos += 2;

    return $casos;
}
