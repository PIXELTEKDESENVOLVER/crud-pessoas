<?php

declare(strict_types=1);

namespace App\Repository;

/** O que o cadastro de pacientes precisa saber das consultas para o 409 de exclusão. */
interface ConsultasDoPaciente
{
    /** Consultas do paciente em qualquer status (bloqueiam a exclusão). */
    public function contarDoPaciente(int $pacienteId): int;
}
