<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\StatusConsulta;
use PDO;

/**
 * Agregações do painel em SQL portátil (COUNT, GROUP BY e JOIN), iguais no
 * SQLite e no MySQL. O PDO do MySQL devolve números como texto: tudo sai (int).
 */
final class PdoPainelRepository implements PainelRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function statusEntre(string $inicio, string $fim): array
    {
        $statement = $this->pdo->prepare(
            'SELECT status, COUNT(*) AS total
               FROM consultas
              WHERE data_hora >= :inicio AND data_hora < :fim
              GROUP BY status',
        );
        $statement->execute(['inicio' => $inicio, 'fim' => $fim]);

        $contagens = array_fill_keys(StatusConsulta::TODOS, 0);

        foreach ($statement->fetchAll() as $linha) {
            $contagens[(string) $linha['status']] = (int) $linha['total'];
        }

        return $contagens;
    }

    public function especialidadesEntre(string $inicio, string $fim): array
    {
        $statement = $this->pdo->prepare(
            "SELECT m.especialidade, COUNT(*) AS total
               FROM consultas c
               JOIN medicos m ON m.id = c.medico_id
              WHERE c.data_hora >= :inicio AND c.data_hora < :fim AND c.status <> 'cancelada'
              GROUP BY m.especialidade
              ORDER BY total DESC, m.especialidade",
        );
        $statement->execute(['inicio' => $inicio, 'fim' => $fim]);

        $contagens = [];

        foreach ($statement->fetchAll() as $linha) {
            $contagens[(string) $linha['especialidade']] = (int) $linha['total'];
        }

        return $contagens;
    }

    public function totalPacientes(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM pacientes')->fetchColumn();
    }
}
