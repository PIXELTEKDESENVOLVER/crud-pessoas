<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Consulta;
use App\Domain\ConsultaListada;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;

/**
 * Persistência de consultas. Não há atualizar nem remover: a consulta só
 * muda de status (cancelar preserva o histórico).
 */
interface ConsultaRepository
{
    /** Grava com o status da consulta; horario_ativo fica NULL se ela nasce cancelada. */
    public function criar(Consulta $consulta): Consulta;

    public function buscar(int $id): ?Consulta;

    public function detalhar(int $id): ?ConsultaListada;

    /**
     * Ordenadas por data_hora e id.
     *
     * @return ConsultaListada[]
     */
    public function listar(FiltroConsultas $filtro): array;

    /** Há consulta não cancelada deste médico neste horário? */
    public function medicoOcupado(int $medicoId, Horario $horario): bool;

    /** Há consulta não cancelada deste paciente neste horário? */
    public function pacienteOcupado(int $pacienteId, Horario $horario): bool;

    /**
     * Troca o status só se ele ainda for o esperado (UPDATE ... WHERE status = :esperado).
     * false quando nenhuma linha mudou: o id não existe ou alguém mudou antes.
     */
    public function mudarStatus(int $id, string $esperado, string $novo): bool;
}
