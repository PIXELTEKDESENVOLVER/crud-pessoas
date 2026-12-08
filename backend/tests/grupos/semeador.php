<?php

declare(strict_types=1);

use App\Database\Semeador;
use App\Domain\Cpf;
use App\Domain\Paciente;

/**
 * O seed de demonstração: cria os pacientes só quando o banco está vazio,
 * para um restart do container nunca duplicar ninguém.
 */
function testeSemeador(): int
{
    $casos = 0;

    $repositorio = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $semeador = new Semeador($repositorio);

    afirmarIgual(6, $semeador->semear(), 'num banco vazio cria as 6 pacientes de demonstração');
    $casos++;
    afirmarIgual(6, count($repositorio->todos()), 'e elas ficam gravadas');
    $casos++;
    afirmarIgual(0, $semeador->semear(), 'rodar de novo não cria ninguém');
    $casos++;
    afirmarIgual(6, count($repositorio->todos()), 'e não duplica');
    $casos++;

    $comGente = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $comGente->criar(pacienteDeTeste(null, 'Paciente Real', '11144477735', ['rg' => 'MG-1', 'nome_genitora' => 'Mãe Real']));
    afirmarIgual(0, (new Semeador($comGente))->semear(), 'banco que já tem alguém não recebe o seed');
    $casos++;

    return $casos;
}
