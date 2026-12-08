<?php

declare(strict_types=1);

use App\Database\Semeador;
use App\Domain\Paciente;
use App\Domain\Especialidades;
use App\Domain\Medico;
use App\Domain\MedicoValidator;
use App\Domain\PacienteValidator;
use App\Repository\PdoMedicoRepository;

/**
 * O seed de demonstração: cria os pacientes só quando o banco está vazio,
 * para um restart do container nunca duplicar ninguém.
 */
function testeSemeador(): int
{
    $casos = 0;

    $repositorio = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $medicos = new PdoMedicoRepository(bancoEmMemoria(), relogioDeTeste());
    $semeador = new Semeador($repositorio, $medicos);

    afirmarIgual(['pacientes' => 40, 'medicos' => 8], $semeador->semear(), 'num banco vazio cria 40 pacientes e 8 médicos');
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

    // Etapa 3: os médicos de demonstração.
    $todosMedicos = $medicos->todos();
    $recusadosMedicos = [];
    foreach ($todosMedicos as $m) {
        $erros = (new MedicoValidator())->validar([
            'nome' => $m->nome(), 'crm_numero' => $m->crmNumero(), 'crm_uf' => $m->crmUf(), 'especialidade' => $m->especialidade(),
        ])->erros();
        if ($erros !== []) {
            $recusadosMedicos[$m->nome()] = $erros;
        }
    }
    afirmarIgual([], $recusadosMedicos, 'os 8 médicos passam no MedicoValidator');
    $casos++;
    $especialidades = array_map(static fn (Medico $m): string => $m->especialidade(), $todosMedicos);
    sort($especialidades);
    $esperadas = Especialidades::TODAS;
    sort($esperadas);
    afirmarIgual($esperadas, $especialidades, 'um médico por especialidade');
    $casos++;
    $inativos = array_values(array_filter($todosMedicos, static fn (Medico $m): bool => !$m->ativo()));
    afirmarIgual(['Psiquiatria'], array_map(static fn (Medico $m): string => $m->especialidade(), $inativos), 'exatamente 1 inativo, o de Psiquiatria');
    $casos++;

    afirmarIgual(['pacientes' => 0, 'medicos' => 0], $semeador->semear(), 'rodar de novo não cria ninguém');
    $casos++;
    afirmarIgual(40, count($repositorio->todos()), 'e não duplica');
    $casos++;

    $comGente = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $comGente->criar(pacienteDeTeste(null, 'Paciente Real', '11144477735', ['rg' => 'MG-1', 'nome_genitora' => 'Mãe Real']));
    afirmarIgual(
        ['pacientes' => 0, 'medicos' => 8],
        (new Semeador($comGente, new PdoMedicoRepository(bancoEmMemoria(), relogioDeTeste())))->semear(),
        'com pacientes e sem médicos, semeia só os médicos',
    );
    $casos++;

    return $casos;
}
