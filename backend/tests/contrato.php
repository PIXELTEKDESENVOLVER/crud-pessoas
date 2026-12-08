<?php

declare(strict_types=1);

use App\Domain\Cpf;
use App\Domain\Paciente;
use App\Repository\PacienteRepository;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

/**
 * O contrato de PacienteRepository, escrito uma vez e rodado contra as duas
 * implementações: PdoPacienteRepository (SQLite) e PacienteRepositoryEmMemoria.
 *
 * $onde entra no prefixo de cada asserção porque um dublê que mente sozinho
 * não prova nada: quando um caso falha, a mensagem diz qual lado quebrou.
 * O contrato é o da interface, não o do SQLite — por isso nada aqui fala de
 * INSERT, lastInsertId ou rowCount.
 *
 * $relogio é o mesmo injetado no repositório: a data de cadastro tem de ser
 * exatamente a dele, e não "alguma data parecida".
 */
function contrato(PacienteRepository $repositorio, string $onde, RelogioFixo $relogio): int
{
    $casos = 0;

    afirmarIgual([], $repositorio->todos(), "[$onde] a coleção começa vazia");
    $casos++;

    $maria = $repositorio->criar(
        new Paciente(null, 'Maria da Silva', new Cpf('111.444.777-35'), 'MG-1234', 'Ana Lima'),
    );

    afirmar("[$onde] criar devolve o paciente com o id gravado", $maria->id() !== null);
    $casos++;
    afirmarIgual(
        ['Maria da Silva', '11144477735', 'MG-1234', 'Ana Lima'],
        [$maria->nome(), $maria->cpf()->digitos(), $maria->rg(), $maria->nomeGenitora()],
        "[$onde] criar devolve os quatro campos inteiros",
    );
    $casos++;
    afirmarIgual(
        RelogioDoSistema::carimboUtc($relogio->agora()),
        $maria->criadoEm(),
        "[$onde] criar grava a data de cadastro do relógio, em UTC",
    );
    $casos++;

    $lida = $repositorio->buscar((int) $maria->id());
    afirmar(
        "[$onde] buscar devolve o paciente gravado",
        $lida instanceof Paciente && $lida->nome() === 'Maria da Silva',
    );
    $casos++;
    afirmarIgual(null, $repositorio->buscar(99), "[$onde] buscar de id ausente devolve null");
    $casos++;
    afirmarIgual(
        (int) $maria->id(),
        $repositorio->buscarPorCpf('11144477735')?->id(),
        "[$onde] buscarPorCpf acha pelo CPF só com dígitos",
    );
    $casos++;
    afirmarIgual(null, $repositorio->buscarPorCpf('52998224725'), "[$onde] buscarPorCpf de CPF ausente devolve null");
    $casos++;

    $repositorio->criar(new Paciente(null, 'Zeca Prado', new Cpf('52998224725'), 'SP-1', 'Rita Prado'));
    $repositorio->criar(new Paciente(null, 'ana Clara', new Cpf('12345678909'), 'RJ-2', 'Bia Clara'));
    $repositorio->criar(new Paciente(null, 'Érica Melo', new Cpf('74682489070'), 'BA-3', 'Lia Melo'));
    $repositorio->criar(new Paciente(null, 'Álvaro Reis', new Cpf('98765432100'), 'PE-4', 'Rosa Reis'));

    afirmarIgual(
        ['Álvaro Reis', 'ana Clara', 'Érica Melo', 'Maria da Silva', 'Zeca Prado'],
        array_map(static fn (Paciente $paciente): string => $paciente->nome(), $repositorio->todos()),
        "[$onde] todos ordena por nome sem diferenciar maiúsculas nem acentos",
    );
    $casos++;
    afirmar("[$onde] todos devolve Paciente, não array", $repositorio->todos()[0] instanceof Paciente);
    $casos++;

    $alterada = new Paciente((int) $maria->id(), 'Maria Santos', new Cpf('11144477735'), 'MG-1', 'Ana Lima');
    afirmarIgual(true, $repositorio->atualizar($alterada), "[$onde] atualizar de id existente devolve true");
    $casos++;
    afirmarIgual(
        'Maria Santos',
        $repositorio->buscar((int) $maria->id())?->nome(),
        "[$onde] e a alteração fica gravada",
    );
    $casos++;
    afirmarIgual(
        $maria->criadoEm(),
        $repositorio->buscar((int) $maria->id())?->criadoEm(),
        "[$onde] atualizar não muda a data de cadastro",
    );
    $casos++;
    // Mesmos dados no mesmo instante: nada muda na linha, mas ela existe.
    // O MySQL conta só linhas alteradas por padrão e devolveria 0 aqui.
    afirmarIgual(true, $repositorio->atualizar($alterada), "[$onde] atualizar com dados idênticos devolve true");
    $casos++;

    afirmarIgual(false, $repositorio->atualizar(
        new Paciente(99, 'Fantasma', new Cpf('39053344705'), 'X-1', 'Y'),
    ), "[$onde] atualizar de id ausente devolve false");
    $casos++;
    afirmarIgual(5, count($repositorio->todos()), "[$onde] e atualizar de id ausente não cria ninguém");
    $casos++;

    afirmarIgual(true, $repositorio->remover((int) $maria->id()), "[$onde] remover de id existente devolve true");
    $casos++;
    afirmarIgual(null, $repositorio->buscar((int) $maria->id()), "[$onde] e o paciente some");
    $casos++;
    afirmarIgual(false, $repositorio->remover((int) $maria->id()), "[$onde] remover repetido devolve false");
    $casos++;

    $erro = capturar(static fn (): Paciente => $repositorio->criar(
        new Paciente(null, 'Outra Maria', new Cpf('52998224725'), 'MG-9', 'Ana Lima'),
    ));
    afirmar(
        "[$onde] criar com CPF repetido recusa em vez de sobrescrever",
        $erro instanceof PDOException,
        'recebi ' . $erro::class,
    );
    $casos++;
    // O ErrorHandler só vira cpf_conflict se a mensagem do banco citar o CPF.
    $mensagem = $erro instanceof PDOException ? strtolower($erro->getMessage()) : '';
    afirmar(
        "[$onde] e a mensagem do banco cita o CPF como duplicado (23000)",
        $erro instanceof PDOException && (string) $erro->getCode() === '23000' && str_contains($mensagem, 'cpf')
            && (str_contains($mensagem, 'unique') || str_contains($mensagem, 'duplicate')),
        'recebi ' . $mensagem,
    );
    $casos++;

    // Letras fora da tabela de acentos e pontuação: a ordem é a dos bytes
    // de nome_busca nos três repositórios (o MySQL não pode "dobrar" o Ł).
    foreach ([
        ['Łukasz Nowak', '12345678062'],
        ['Marta Dias', '23456789173'],
        ["D-Ávila Costa", '34567891228'],
        ["D'Ávila Costa", '45678912364'],
    ] as [$nome, $cpf]) {
        $repositorio->criar(new Paciente(null, $nome, new Cpf($cpf), 'SP-1', 'Mãe'));
    }
    afirmarIgual(
        ['Álvaro Reis', 'ana Clara', "D'Ávila Costa", 'D-Ávila Costa', 'Érica Melo', 'Marta Dias', 'Zeca Prado', 'Łukasz Nowak'],
        array_map(static fn (Paciente $p): string => $p->nome(), $repositorio->todos()),
        "[$onde] ordem por bytes de nome_busca, igual em todos os bancos",
    );
    $casos++;

    return $casos;
}
