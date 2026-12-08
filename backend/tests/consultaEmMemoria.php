<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Domain\Consulta;
use App\Domain\ConsultaListada;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\StatusConsulta;
use App\Repository\ConsultaRepository;
use App\Repository\ConsultasDoMedico;
use App\Repository\ConsultasDoPaciente;
use App\Repository\MedicoRepository;
use App\Repository\PacienteRepository;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;

/**
 * A segunda implementação de ConsultaRepository: a mesma coleção, sem SQL.
 * Copia do banco o que o contrato promete: ordem por data_hora e id, os nomes
 * do "JOIN" (lidos dos repositórios de paciente e médico) e os dois UNIQUE de
 * horario_ativo, com o mesmo PDOException 23000. Um dublê mais permissivo que
 * o banco esconderia o conflito em vez de revelar.
 */
final class ConsultaRepositoryEmMemoria implements ConsultaRepository, ConsultasDoMedico, ConsultasDoPaciente
{
    /** @var array<int, Consulta> */
    private array $consultas = [];

    private int $proximoId = 1;

    public function __construct(
        private readonly Relogio $relogio,
        private readonly PacienteRepository $pacientes,
        private readonly MedicoRepository $medicos,
    ) {
    }

    public function criar(Consulta $consulta): Consulta
    {
        if ($consulta->status() !== StatusConsulta::CANCELADA) {
            $this->recusarVagaOcupada($consulta->medicoId(), $consulta->pacienteId(), $consulta->dataHora());
        }

        $gravada = new Consulta(
            $this->proximoId++,
            $consulta->pacienteId(),
            $consulta->medicoId(),
            $consulta->dataHora(),
            $consulta->status(),
            $consulta->observacao(),
            RelogioDoSistema::carimboUtc($this->relogio->agora()),
        );
        $this->consultas[(int) $gravada->id()] = $gravada;

        return $gravada;
    }

    public function buscar(int $id): ?Consulta
    {
        return $this->consultas[$id] ?? null;
    }

    public function detalhar(int $id): ?ConsultaListada
    {
        $consulta = $this->buscar($id);

        return $consulta === null ? null : $this->listada($consulta);
    }

    public function listar(FiltroConsultas $filtro): array
    {
        $encontradas = array_filter(
            $this->consultas,
            static fn (Consulta $c): bool => ($filtro->data === null || $c->dataHora()->data() === $filtro->data)
                && ($filtro->medicoId === null || $c->medicoId() === $filtro->medicoId)
                && ($filtro->pacienteId === null || $c->pacienteId() === $filtro->pacienteId)
                && ($filtro->status === null || $c->status() === $filtro->status),
        );

        usort($encontradas, static fn (Consulta $a, Consulta $b): int
            => [$a->dataHora()->valor(), $a->id()] <=> [$b->dataHora()->valor(), $b->id()]);

        return array_map([$this, 'listada'], $encontradas);
    }

    public function medicoOcupado(int $medicoId, Horario $horario): bool
    {
        return $this->ativaNaVaga(static fn (Consulta $c): bool => $c->medicoId() === $medicoId, $horario);
    }

    public function pacienteOcupado(int $pacienteId, Horario $horario): bool
    {
        return $this->ativaNaVaga(static fn (Consulta $c): bool => $c->pacienteId() === $pacienteId, $horario);
    }

    public function mudarStatus(int $id, string $esperado, string $novo): bool
    {
        $atual = $this->consultas[$id] ?? null;

        if ($atual === null || $atual->status() !== $esperado) {
            return false;
        }

        $this->consultas[$id] = new Consulta($id, $atual->pacienteId(), $atual->medicoId(), $atual->dataHora(), $novo, $atual->observacao(), $atual->criadoEm());

        return true;
    }

    public function contarTodas(int $medicoId): int
    {
        return count(array_filter($this->consultas, static fn (Consulta $c): bool => $c->medicoId() === $medicoId));
    }

    public function contarPendentes(int $medicoId): int
    {
        $agora = $this->relogio->agora();

        return count(array_filter(
            $this->consultas,
            static fn (Consulta $c): bool => $c->medicoId() === $medicoId
                && in_array($c->status(), [StatusConsulta::AGENDADA, StatusConsulta::CONFIRMADA], true)
                && $c->dataHora()->momento() >= $agora,
        ));
    }

    public function contarDoPaciente(int $pacienteId): int
    {
        return count(array_filter($this->consultas, static fn (Consulta $c): bool => $c->pacienteId() === $pacienteId));
    }

    private function ativaNaVaga(callable $deQuem, Horario $horario): bool
    {
        foreach ($this->consultas as $consulta) {
            if ($consulta->status() !== StatusConsulta::CANCELADA
                && $consulta->dataHora()->valor() === $horario->valor()
                && $deQuem($consulta)) {
                return true;
            }
        }

        return false;
    }

    private function recusarVagaOcupada(int $medicoId, int $pacienteId, Horario $horario): void
    {
        if ($this->medicoOcupado($medicoId, $horario) || $this->pacienteOcupado($pacienteId, $horario)) {
            throw new PDOException('UNIQUE constraint failed: consultas.horario_ativo', 23000);
        }
    }

    private function listada(Consulta $consulta): ConsultaListada
    {
        $medico = $this->medicos->buscar($consulta->medicoId());

        return new ConsultaListada(
            $consulta,
            (string) $this->pacientes->buscar($consulta->pacienteId())?->nome(),
            (string) $medico?->nome(),
            (string) $medico?->especialidade(),
        );
    }
}
