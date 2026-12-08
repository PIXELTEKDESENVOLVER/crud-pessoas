<?php

declare(strict_types=1);

use App\Database\Semeador;
use App\Domain\Paciente;
use App\Domain\Especialidades;
use App\Domain\Medico;
use App\Domain\MedicoValidator;
use App\Domain\PacienteValidator;
use App\Domain\ConsultaListada;
use App\Domain\FiltroConsultas;
use App\Repository\PdoConsultaRepository;
use App\Repository\PdoMedicoRepository;
use App\Repository\PdoPacienteRepository;
use App\Tempo\Relogio;

/**
 * O seed de demonstração: cria os pacientes só quando o banco está vazio,
 * para um restart do container nunca duplicar ninguém.
 */
/**
 * Os quatro sobre o mesmo PDO: as consultas têm chave estrangeira para pacientes e médicos.
 * @return array{0: Semeador, 1: PdoPacienteRepository, 2: PdoMedicoRepository, 3: PdoConsultaRepository}
 */
function semeadorSobre(PDO $pdo, Relogio $relogio): array
{
    $pacientes = new PdoPacienteRepository($pdo, $relogio);
    $medicos = new PdoMedicoRepository($pdo, $relogio);
    $consultas = new PdoConsultaRepository($pdo, $relogio);

    return [new Semeador($pacientes, $medicos, $consultas, $relogio), $pacientes, $medicos, $consultas];
}

function testeSemeador(): int
{
    $casos = 0;

    [$semeador, $repositorio, $medicos] = semeadorSobre(bancoEmMemoria(), relogioDeTeste());
    $criados = $semeador->semear();

    afirmarIgual([40, 8], [$criados['pacientes'], $criados['medicos']], 'num banco vazio cria 40 pacientes e 8 médicos');
    afirmar('e consultas', $criados['consultas'] > 0);
    $casos++;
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

    afirmarIgual(['pacientes' => 0, 'medicos' => 0, 'consultas' => 0], $semeador->semear(), 'rodar de novo não cria nada');
    $casos++;
    afirmarIgual(40, count($repositorio->todos()), 'e não duplica');
    $casos++;

    [$comGente, $pacientesReais] = semeadorSobre(bancoEmMemoria(), relogioDeTeste());
    $pacientesReais->criar(pacienteDeTeste(null, 'Paciente Real', '11144477735', ['rg' => 'MG-1', 'nome_genitora' => 'Mãe Real']));
    $soMedicos = $comGente->semear();
    afirmarIgual([0, 8], [$soMedicos['pacientes'], $soMedicos['medicos']], 'com pacientes e sem médicos, semeia só os médicos');
    $casos++;

    return $casos;
}

/** Etapa 4: as consultas de demonstração, de hoje − 30 a hoje + 14 dias. */
function testeSemeadorDeConsultas(): int
{
    $casos = 0;
    $relogio = relogioDeTeste(); // segunda, 07/12/2026, 10:00
    [$semeador, , $medicos, $consultas] = semeadorSobre(bancoEmMemoria(), $relogio);
    $criados = $semeador->semear();
    $todas = $consultas->listar(new FiltroConsultas());

    afirmarIgual($criados['consultas'], count($todas), 'o número devolvido é o gravado');
    afirmar('cerca de uma por médico ativo por dia (entre 200 e 400)', count($todas) >= 200 && count($todas) <= 400, 'recebi ' . count($todas));
    $casos += 2;

    $status = array_unique(array_map(static fn (ConsultaListada $c): string => $c->consulta->status(), $todas));
    sort($status);
    afirmarIgual(['agendada', 'cancelada', 'confirmada', 'faltou', 'realizada'], $status, 'os 5 status aparecem');
    $casos++;

    $hoje = array_filter($todas, static fn (ConsultaListada $c): bool => $c->consulta->dataHora()->data() === '2026-12-07');
    afirmar('ao menos 3 consultas hoje', count($hoje) >= 3, 'recebi ' . count($hoje));
    $antes = array_filter($hoje, static fn (ConsultaListada $c): bool => $c->consulta->dataHora()->momento() < $relogio->agora());
    afirmar('hoje tem consultas antes e depois das 10:00', $antes !== [] && count($antes) < count($hoje));
    $casos += 2;

    $foraDaGrade = [];
    $foraDoPeriodo = [];
    $incoerentes = [];
    $inativos = array_map(static fn ($m): int => (int) $m->id(), array_filter($medicos->todos(), static fn ($m): bool => !$m->ativo()));
    $doInativo = 0;
    $vagasMedico = [];
    $vagasPaciente = [];

    foreach ($todas as $listada) {
        $c = $listada->consulta;
        $momento = $c->dataHora()->momento();
        $minutos = (int) $momento->format('G') * 60 + (int) $momento->format('i');

        if ($momento->format('N') === '7' || !in_array($momento->format('i'), ['00', '30'], true) || $minutos < 420 || $minutos > 1110) {
            $foraDaGrade[] = $c->dataHora()->valor();
        }

        if ($c->dataHora()->data() < '2026-11-07' || $c->dataHora()->data() > '2026-12-21') {
            $foraDoPeriodo[] = $c->dataHora()->valor();
        }

        $dia = $c->dataHora()->data();
        $passou = $momento < $relogio->agora();
        $coerente = match (true) {
            $dia < '2026-12-07' => in_array($c->status(), ['realizada', 'faltou', 'cancelada'], true),
            $dia > '2026-12-07' => in_array($c->status(), ['agendada', 'cancelada'], true),
            $passou => in_array($c->status(), ['realizada', 'faltou', 'confirmada'], true),
            default => in_array($c->status(), ['agendada', 'confirmada'], true),
        };

        if (!$coerente) {
            $incoerentes[] = $c->dataHora()->valor() . ' ' . $c->status();
        }

        if (in_array($c->medicoId(), $inativos, true)) {
            $doInativo++;
        }

        if ($c->status() !== 'cancelada') {
            $vagasMedico[] = $c->medicoId() . '@' . $c->dataHora()->valor();
            $vagasPaciente[] = $c->pacienteId() . '@' . $c->dataHora()->valor();
        }
    }

    afirmarIgual([], $foraDaGrade, 'nenhuma em domingo ou fora da grade');
    afirmarIgual([], $foraDoPeriodo, 'todas entre hoje − 30 e hoje + 14');
    afirmarIgual([], $incoerentes, 'o status combina com o tempo');
    afirmarIgual(0, $doInativo, 'nenhuma do médico inativo');
    afirmarIgual(count($vagasMedico), count(array_unique($vagasMedico)), 'nenhum médico em duas vagas iguais');
    afirmarIgual(count($vagasPaciente), count(array_unique($vagasPaciente)), 'nenhum paciente em duas vagas iguais');
    $casos += 6;

    // Determinístico: o mesmo relógio, em outro banco, dá as mesmas consultas.
    [$outro, , , $outrasConsultas] = semeadorSobre(bancoEmMemoria(), $relogio);
    $outro->semear();
    $resumo = static fn (array $lista): array => array_map(
        static fn (ConsultaListada $c): string => implode('|', [$c->consulta->dataHora()->valor(), $c->pacienteNome, $c->medicoNome, $c->consulta->status()]),
        $lista,
    );
    afirmarIgual($resumo($todas), $resumo($outrasConsultas->listar(new FiltroConsultas())), 'rodar em bancos novos dá o mesmo resultado');
    $casos++;

    // O banco da Etapa 3: pacientes e médicos já lá, consultas vazias.
    $pdo = bancoEmMemoria();
    [$primeiro] = semeadorSobre($pdo, $relogio);
    $primeiro->semear();
    $pdo->exec('DELETE FROM consultas');
    [$daEtapa3] = semeadorSobre($pdo, $relogio);
    $soConsultas = $daEtapa3->semear();
    afirmarIgual([0, 0, true], [$soConsultas['pacientes'], $soConsultas['medicos'], $soConsultas['consultas'] > 0], 'banco da Etapa 3 ganha só as consultas');
    $casos++;

    // Num domingo a clínica não abre: nenhuma consulta hoje.
    $domingo = relogioAs('2026-12-13 10:00:00');
    [$semeadorDeDomingo, , , $deDomingo] = semeadorSobre(bancoEmMemoria(), $domingo);
    $semeadorDeDomingo->semear();
    afirmarIgual([], $deDomingo->listar(new FiltroConsultas(data: '2026-12-13')), 'num domingo não há consultas hoje');
    $casos++;

    return $casos;
}

/** O usuário da recepção: criado só quando não há nenhum usuário, com a senha didática do README. */
function testeSemeadorDeUsuarios(): int
{
    $repo = new App\Repository\PdoAutenticacaoRepository(bancoEmMemoria(), relogioDeTeste());
    $semeador = new App\Database\SemeadorDeUsuarios($repo);

    afirmarIgual(1, $semeador->semear(), 'banco sem usuários: cria um');
    $usuario = $repo->buscarPorEmail('recepcao@clinica.local');
    afirmar('o e-mail é recepcao@clinica.local e a senha confere', $usuario !== null && password_verify('recepcao123', $usuario->senhaHash()));
    afirmarIgual('Recepção', $usuario?->nome(), 'com o nome Recepção');
    afirmarIgual(0, $semeador->semear(), 'de novo: não duplica');

    return 4;
}
