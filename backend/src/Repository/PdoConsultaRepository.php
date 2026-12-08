<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Consulta;
use App\Domain\ConsultaListada;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\StatusConsulta;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * Persistência de consultas com PDO, SQL portátil (SQLite e MySQL).
 * Também responde às contagens que médico e paciente usam nos 409; o
 * relógio diz o que é "futuro" em contarPendentes.
 */
final class PdoConsultaRepository implements ConsultaRepository, ConsultasDoMedico, ConsultasDoPaciente
{
    private const SELECT_LISTADA = 'SELECT c.id, c.paciente_id, c.medico_id, c.data_hora, c.status, c.observacao, c.criado_em,
                p.nome AS paciente_nome, m.nome AS medico_nome, m.especialidade AS medico_especialidade
           FROM consultas c
           JOIN pacientes p ON p.id = c.paciente_id
           JOIN medicos m ON m.id = c.medico_id';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
    ) {
    }

    public function criar(Consulta $consulta): Consulta
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO consultas (paciente_id, medico_id, data_hora, horario_ativo, status, observacao, criado_em, atualizado_em)
             VALUES (:paciente_id, :medico_id, :data_hora, :horario_ativo, :status, :observacao, :criado_em, :atualizado_em)',
        );

        $agora = $this->carimbo();
        $statement->execute([
            'paciente_id' => $consulta->pacienteId(),
            'medico_id' => $consulta->medicoId(),
            'data_hora' => $consulta->dataHora()->valor(),
            'horario_ativo' => self::horarioAtivo($consulta->status(), $consulta->dataHora()->valor()),
            'status' => $consulta->status(),
            'observacao' => $consulta->observacao(),
            'criado_em' => $agora,
            'atualizado_em' => $agora,
        ]);

        $id = (int) $this->pdo->lastInsertId();

        return $this->buscar($id) ?? throw new RuntimeException('A consulta gravada não foi encontrada.');
    }

    public function buscar(int $id): ?Consulta
    {
        $statement = $this->pdo->prepare(
            'SELECT id, paciente_id, medico_id, data_hora, status, observacao, criado_em FROM consultas WHERE id = :id',
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function detalhar(int $id): ?ConsultaListada
    {
        $statement = $this->pdo->prepare(self::SELECT_LISTADA . ' WHERE c.id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrateListada($row);
    }

    public function listar(FiltroConsultas $filtro): array
    {
        $condicoes = [];
        $parametros = [];

        if ($filtro->data !== null) {
            // O dia como intervalo calculado no PHP: igual no texto do SQLite e no DATETIME do MySQL.
            $inicio = new DateTimeImmutable($filtro->data, new DateTimeZone(RelogioDoSistema::FUSO));
            $condicoes[] = 'c.data_hora >= :inicio AND c.data_hora < :fim';
            $parametros['inicio'] = $inicio->format('Y-m-d 00:00:00');
            $parametros['fim'] = $inicio->modify('+1 day')->format('Y-m-d 00:00:00');
        }

        if ($filtro->medicoId !== null) {
            $condicoes[] = 'c.medico_id = :medico_id';
            $parametros['medico_id'] = $filtro->medicoId;
        }

        if ($filtro->pacienteId !== null) {
            $condicoes[] = 'c.paciente_id = :paciente_id';
            $parametros['paciente_id'] = $filtro->pacienteId;
        }

        if ($filtro->status !== null) {
            $condicoes[] = 'c.status = :status';
            $parametros['status'] = $filtro->status;
        }

        $where = $condicoes === [] ? '' : ' WHERE ' . implode(' AND ', $condicoes);
        $statement = $this->pdo->prepare(self::SELECT_LISTADA . $where . ' ORDER BY c.data_hora, c.id');
        $statement->execute($parametros);

        return array_map([$this, 'hydrateListada'], $statement->fetchAll());
    }

    public function medicoOcupado(int $medicoId, Horario $horario): bool
    {
        return $this->existe('medico_id = :id AND horario_ativo = :horario', ['id' => $medicoId, 'horario' => $horario->valor()]);
    }

    public function pacienteOcupado(int $pacienteId, Horario $horario): bool
    {
        return $this->existe('paciente_id = :id AND horario_ativo = :horario', ['id' => $pacienteId, 'horario' => $horario->valor()]);
    }

    public function mudarStatus(int $id, string $esperado, string $novo): bool
    {
        // horario_ativo sai de data_hora (cancelada libera a vaga): a própria linha diz o horário.
        $ativo = $novo === StatusConsulta::CANCELADA ? 'NULL' : 'data_hora';
        $statement = $this->pdo->prepare(
            "UPDATE consultas
                SET status = :novo, horario_ativo = $ativo, atualizado_em = :atualizado_em
              WHERE id = :id AND status = :esperado",
        );
        $statement->execute(['novo' => $novo, 'atualizado_em' => $this->carimbo(), 'id' => $id, 'esperado' => $esperado]);

        return $statement->rowCount() > 0;
    }

    public function contarTodas(int $medicoId): int
    {
        return $this->contar('medico_id = :id', ['id' => $medicoId]);
    }

    public function contarPendentes(int $medicoId): int
    {
        return $this->contar(
            "medico_id = :id AND status IN ('agendada', 'confirmada') AND data_hora >= :agora",
            ['id' => $medicoId, 'agora' => $this->relogio->agora()->format('Y-m-d H:i:s')],
        );
    }

    public function contarDoPaciente(int $pacienteId): int
    {
        return $this->contar('paciente_id = :id', ['id' => $pacienteId]);
    }

    private static function horarioAtivo(string $status, string $dataHora): ?string
    {
        return $status === StatusConsulta::CANCELADA ? null : $dataHora;
    }

    /** @param array<string, int|string> $parametros */
    private function contar(string $condicao, array $parametros): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM consultas WHERE ' . $condicao);
        $statement->execute($parametros);

        return (int) $statement->fetchColumn();
    }

    /** @param array<string, int|string> $parametros */
    private function existe(string $condicao, array $parametros): bool
    {
        return $this->contar($condicao, $parametros) > 0;
    }

    private function carimbo(): string
    {
        return RelogioDoSistema::carimboUtc($this->relogio->agora());
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Consulta
    {
        return new Consulta(
            (int) $row['id'],
            (int) $row['paciente_id'],
            (int) $row['medico_id'],
            Horario::de((string) $row['data_hora']) ?? throw new RuntimeException('data_hora inválida no banco: ' . $row['data_hora']),
            (string) $row['status'],
            (string) $row['observacao'],
            (string) $row['criado_em'],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateListada(array $row): ConsultaListada
    {
        return new ConsultaListada(
            $this->hydrate($row),
            (string) $row['paciente_nome'],
            (string) $row['medico_nome'],
            (string) $row['medico_especialidade'],
        );
    }
}
