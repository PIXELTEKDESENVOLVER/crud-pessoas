<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Implementação provisória: ainda não existe tabela de consultas, então
 * nenhum médico tem consulta. A Etapa 4 troca esta classe no Bootstrap.
 */
final class SemConsultas implements ConsultasDoMedico
{
    public function contarTodas(int $medicoId): int
    {
        return 0;
    }

    public function contarPendentes(int $medicoId): int
    {
        return 0;
    }
}
