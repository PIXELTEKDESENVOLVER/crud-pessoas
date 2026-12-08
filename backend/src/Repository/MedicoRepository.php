<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Medico;

/**
 * Persistência de médicos. O serviço depende só desta interface (DIP).
 */
interface MedicoRepository
{
    /**
     * Ordenados pelo nome sem acento.
     *
     * @return Medico[]
     */
    public function todos(bool $somenteAtivos = false): array;

    public function buscar(int $id): ?Medico;

    public function buscarPorCrm(string $numero, string $uf): ?Medico;

    public function criar(Medico $medico): Medico;

    /** false quando o id não existe mais. */
    public function atualizar(Medico $medico): bool;

    /** false quando o id não existe. */
    public function remover(int $id): bool;
}
