<?php

declare(strict_types=1);

use App\Database\Semeador;
use App\Domain\Paciente;
use App\Domain\PacienteValidator;

/**
 * O seed de demonstração: cria os pacientes só quando o banco está vazio,
 * para um restart do container nunca duplicar ninguém.
 */
function testeSemeador(): int
{
    $casos = 0;

    $repositorio = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $semeador = new Semeador($repositorio);

    afirmarIgual(40, $semeador->semear(), 'num banco vazio cria os 40 pacientes de demonstração');
    $casos++;
    $pacientes = $repositorio->todos();
    afirmarIgual(40, count($pacientes), 'e eles ficam gravados');
    $casos++;

    $cpfs = array_map(static fn (Paciente $p): string => $p->cpf()->digitos(), $pacientes);
    afirmarIgual(40, count(array_unique($cpfs)), 'todos os CPFs são distintos');
    $casos++;

    // Cada um passa na mesma validação da API, com o relógio de teste (hoje = 2026-12-07).
    $validador = new PacienteValidator(relogioDeTeste());
    $recusados = [];
    foreach ($pacientes as $p) {
        $erros = $validador->validar([
            'nome' => $p->nome(),
            'cpf' => $p->cpf()->digitos(),
            'rg' => $p->rg(),
            'nome_genitora' => $p->nomeGenitora(),
            'data_nascimento' => $p->dataNascimento(),
            'telefone' => $p->telefone(),
            'convenio' => $p->convenio(),
        ])->erros();
        if ($erros !== []) {
            $recusados[$p->nome()] = $erros;
        }
    }
    afirmarIgual([], $recusados, 'todos passam no PacienteValidator');
    $casos++;

    $anos = static fn (Paciente $p): int => (int) (new DateTimeImmutable($p->dataNascimento()))
        ->diff(new DateTimeImmutable('2026-12-07'))->y;
    afirmar('ao menos 3 crianças com menos de 12 anos', count(array_filter($pacientes, static fn ($p) => $anos($p) < 12)) >= 3);
    $casos++;
    afirmar('ao menos 3 idosos com mais de 65 anos', count(array_filter($pacientes, static fn ($p) => $anos($p) > 65)) >= 3);
    $casos++;
    $particulares = count(array_filter($pacientes, static fn (Paciente $p): bool => $p->convenio() === ''));
    afirmar("cerca de um terço particular (recebi $particulares)", $particulares >= 10 && $particulares <= 17);
    $casos++;

    afirmarIgual(0, $semeador->semear(), 'rodar de novo não cria ninguém');
    $casos++;
    afirmarIgual(40, count($repositorio->todos()), 'e não duplica');
    $casos++;

    $comGente = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $comGente->criar(pacienteDeTeste(null, 'Paciente Real', '11144477735', ['rg' => 'MG-1', 'nome_genitora' => 'Mãe Real']));
    afirmarIgual(0, (new Semeador($comGente))->semear(), 'banco que já tem alguém não recebe o seed');
    $casos++;

    return $casos;
}
