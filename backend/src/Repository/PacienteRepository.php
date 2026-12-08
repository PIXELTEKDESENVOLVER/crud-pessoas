<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Paciente;

/**
 * Contrato de persistência. O serviço depende desta abstração,
 * permitindo trocar SQLite por MySQL sem alterar as regras de negócio.
 */
interface PacienteRepository
{
    /**
     * Em ordem de nome. Com $busca, só quem tem o termo no nome (sem acento nem
     * maiúsculas) ou, se o termo tiver dígitos, no CPF. Busca em branco = todos.
     *
     * @return Paciente[]
     */
    public function todos(string $busca = ''): array;

    public function buscar(int $id): ?Paciente;

    public function buscarPorCpf(string $cpf): ?Paciente;

    public function criar(Paciente $paciente): Paciente;

    /**
     * @return bool true quando o registro existia e foi alterado
     */
    public function atualizar(Paciente $paciente): bool;

    /**
     * @return bool true quando o registro existia e foi removido
     */
    public function remover(int $id): bool;
}
