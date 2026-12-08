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
        pacienteDeTeste(null, 'Maria da Silva', '111.444.777-35', ['rg' => 'MG-1234', 'nome_genitora' => 'Ana Lima']),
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

    $repositorio->criar(pacienteDeTeste(null, 'Zeca Prado', '52998224725', ['rg' => 'SP-1', 'nome_genitora' => 'Rita Prado']));
    $repositorio->criar(pacienteDeTeste(null, 'ana Clara', '12345678909', ['rg' => 'RJ-2', 'nome_genitora' => 'Bia Clara']));
    $repositorio->criar(pacienteDeTeste(null, 'Érica Melo', '74682489070', ['rg' => 'BA-3', 'nome_genitora' => 'Lia Melo']));
    $repositorio->criar(pacienteDeTeste(null, 'Álvaro Reis', '98765432100', ['rg' => 'PE-4', 'nome_genitora' => 'Rosa Reis']));

    afirmarIgual(
        ['Álvaro Reis', 'ana Clara', 'Érica Melo', 'Maria da Silva', 'Zeca Prado'],
        array_map(static fn (Paciente $paciente): string => $paciente->nome(), $repositorio->todos()),
        "[$onde] todos ordena por nome sem diferenciar maiúsculas nem acentos",
    );
    $casos++;
    afirmar("[$onde] todos devolve Paciente, não array", $repositorio->todos()[0] instanceof Paciente);
    $casos++;

    // Etapa 2b: busca por nome (sem acento nem maiúsculas) ou pelos dígitos do CPF.
    $nomes = static fn (string $busca): array => array_map(
        static fn (Paciente $paciente): string => $paciente->nome(),
        $repositorio->todos($busca),
    );
    $buscas = [
        ['erica', ['Érica Melo'], 'busca sem acento acha nome com acento'],
        ['ÁLVARO', ['Álvaro Reis'], 'busca com maiúsculas e acento'],
        ['  da  silva ', ['Maria da Silva'], 'busca com espaços sobrando'],
        ['4447', ['Maria da Silva'], 'busca por parte do CPF'],
        ['111.444', ['Maria da Silva'], 'busca pelo CPF com máscara'],
        ['  ', ['Álvaro Reis', 'ana Clara', 'Érica Melo', 'Maria da Silva', 'Zeca Prado'], 'busca vazia devolve todos'],
        ['zz', [], 'busca sem resultado devolve vazio'],
        ['%', [], '% é texto, não curinga'],
        ['_', [], '_ é texto, não curinga'],
        ["'", [], 'aspas não quebram o SQL'],
        ['!', [], '! (o caractere de escape) é texto'],
    ];
    foreach ($buscas as [$busca, $esperado, $descricao]) {
        afirmarIgual($esperado, $nomes($busca), "[$onde] $descricao");
        $casos++;
    }

    $alterada = pacienteDeTeste((int) $maria->id(), 'Maria Santos', '11144477735', ['rg' => 'MG-1', 'nome_genitora' => 'Ana Lima']);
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
        pacienteDeTeste(99, 'Fantasma', '39053344705', ['rg' => 'X-1', 'nome_genitora' => 'Y']),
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
        pacienteDeTeste(null, 'Outra Maria', '52998224725', ['rg' => 'MG-9', 'nome_genitora' => 'Ana Lima']),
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
        $repositorio->criar(pacienteDeTeste(null, $nome, $cpf, ['rg' => 'SP-1', 'nome_genitora' => 'Mãe']));
    }
    afirmarIgual(
        ['Álvaro Reis', 'ana Clara', "D'Ávila Costa", 'D-Ávila Costa', 'Érica Melo', 'Marta Dias', 'Zeca Prado', 'Łukasz Nowak'],
        array_map(static fn (Paciente $p): string => $p->nome(), $repositorio->todos()),
        "[$onde] ordem por bytes de nome_busca, igual em todos os bancos",
    );
    $casos++;

    // Etapa 2b: nascimento, telefone e convênio fazem a viagem de ida e volta.
    $nova = $repositorio->criar(pacienteDeTeste(null, 'Nina Prado', '56789123482', [
        'data_nascimento' => '2001-02-28',
        'telefone' => '2134567890',
        'convenio' => 'Amil',
    ]));
    $relida = $repositorio->buscar((int) $nova->id());
    afirmarIgual(
        ['2001-02-28', '2134567890', 'Amil'],
        [$relida?->dataNascimento(), $relida?->telefone(), $relida?->convenio()],
        "[$onde] grava e devolve nascimento (Y-m-d), telefone e convênio",
    );
    $casos++;
    $repositorio->atualizar(pacienteDeTeste((int) $nova->id(), 'Nina Prado', '56789123482', [
        'data_nascimento' => '2000-12-31',
        'telefone' => '21987654321',
        'convenio' => '',
    ]));
    $atualizada = $repositorio->buscar((int) $nova->id());
    afirmarIgual(
        ['2000-12-31', '21987654321', ''],
        [$atualizada?->dataNascimento(), $atualizada?->telefone(), $atualizada?->convenio()],
        "[$onde] atualizar troca os três, e convênio vazio volta vazio",
    );
    $casos++;

    return $casos;
}
