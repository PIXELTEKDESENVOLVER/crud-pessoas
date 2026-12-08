<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * O que o cadastro de médicos precisa saber das consultas para os 409.
 * As consultas chegam na Etapa 4: até lá, SemConsultas responde 0.
 */
interface ConsultasDoMedico
{
    /** Consultas do médico em qualquer status (bloqueiam a exclusão). */
    public function contarTodas(int $medicoId): int;

    /** Consultas futuras agendadas ou confirmadas (bloqueiam a desativação). */
    public function contarPendentes(int $medicoId): int;
}
