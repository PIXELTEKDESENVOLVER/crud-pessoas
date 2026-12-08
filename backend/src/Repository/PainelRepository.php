<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * As contagens do painel. Os intervalos chegam prontos (`Y-m-d H:i:s`, hora
 * da clínica, início incluído e fim excluído): quem decide o que é "hoje" e
 * "o mês" é o serviço, com o relógio.
 */
interface PainelRepository
{
    /**
     * Consultas por status no intervalo; os cinco status sempre aparecem.
     *
     * @return array<string, int>
     */
    public function statusEntre(string $inicio, string $fim): array;

    /**
     * Consultas não canceladas por especialidade do médico, maior total primeiro
     * e, no empate, pelo nome.
     *
     * @return array<string, int>
     */
    public function especialidadesEntre(string $inicio, string $fim): array;

    public function totalPacientes(): int;
}
