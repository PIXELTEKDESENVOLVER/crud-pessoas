<?php

declare(strict_types=1);

use App\Domain\PacienteValidator;
use App\Domain\ValidationResult;

/**
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function dadosValidos(array $troca = []): array
{
    return $troca + [
        'nome' => 'Maria da Silva',
        'cpf' => '111.444.777-35',
        'rg' => 'MG-1234',
        'nome_genitora' => 'Ana Lima',
        'data_nascimento' => '1990-05-10',
        'telefone' => '(11) 98765-4321',
        'convenio' => '',
    ];
}

function testeValidacao(): int
{
    $casos = 0;
    $validador = new PacienteValidator(relogioDeTeste());

    $resultado = $validador->validar(dadosValidos());
    afirmarIgual(true, $resultado->valido(), 'aceita os quatro campos válidos');
    $casos++;
    afirmarIgual([], $resultado->erros(), 'sem erro quando aceita');
    $casos++;
    afirmarIgual('11144477735', $resultado->dados()['cpf'], 'normaliza o CPF para dígitos');
    $casos++;

    $espacos = $validador->validar(dadosValidos([
        'nome' => '  Maria   da   Silva  ',
        'nome_genitora' => " Ana\tLima ",
    ]));
    afirmarIgual(
        ['Maria da Silva', 'Ana Lima'],
        [$espacos->dados()['nome'], $espacos->dados()['nome_genitora']],
        'colapsa espaços repetidos nos nomes',
    );
    $casos++;

    $recusas = [
        'nome vazio' => [['nome' => ''], 'O nome é obrigatório.'],
        'nome curto' => [['nome' => 'Jo'], 'O nome deve ter no mínimo 3 caracteres.'],
        'nome com número' => [['nome' => 'Maria 2'], 'O nome contém caracteres inválidos.'],
        'nome longo demais' => [['nome' => str_repeat('a', 121)], 'O nome deve ter no máximo 120 caracteres.'],
        'cpf vazio' => [['cpf' => ''], 'O CPF é obrigatório.'],
        'cpf curto' => [['cpf' => '123'], 'O CPF deve conter 11 dígitos.'],
        'cpf com verificador errado' => [['cpf' => '111.444.777-36'], 'O CPF informado é inválido.'],
        'rg vazio' => [['rg' => ''], 'O RG é obrigatório.'],
        'rg curto' => [['rg' => '123'], 'O RG deve ter entre 4 e 20 caracteres.'],
        'rg com símbolo' => [['rg' => 'MG@1234'], 'O RG contém caracteres inválidos.'],
        'genitora vazia' => [['nome_genitora' => ''], 'O nome da genitora é obrigatório.'],
        'genitora curta' => [['nome_genitora' => 'Al'], 'O nome da genitora deve ter no mínimo 3 caracteres.'],
        'nascimento vazio' => [['data_nascimento' => ''], 'A data de nascimento é obrigatória.'],
        '29 de fevereiro inexistente' => [['data_nascimento' => '2023-02-29'], 'Informe a data de nascimento no formato AAAA-MM-DD.'],
        'mês 13' => [['data_nascimento' => '1990-13-01'], 'Informe a data de nascimento no formato AAAA-MM-DD.'],
        'data com barras' => [['data_nascimento' => '10/05/1990'], 'Informe a data de nascimento no formato AAAA-MM-DD.'],
        'data sem zeros' => [['data_nascimento' => '1990-5-1'], 'Informe a data de nascimento no formato AAAA-MM-DD.'],
        'nascimento amanhã' => [['data_nascimento' => '2026-12-08'], 'A data de nascimento não pode ser no futuro.'],
        '130 anos e um dia' => [['data_nascimento' => '1896-12-06'], 'A data de nascimento não pode ser de mais de 130 anos atrás.'],
        'telefone vazio' => [['telefone' => ''], 'O telefone é obrigatório.'],
        'telefone com 9 dígitos' => [['telefone' => '119876543'], 'Informe o telefone com DDD (10 ou 11 dígitos).'],
        'telefone com +55' => [['telefone' => '+55 11 98765-4321'], 'Informe o telefone com DDD (10 ou 11 dígitos).'],
        'DDD começando com 0' => [['telefone' => '(01) 98765-4321'], 'Informe o telefone com DDD (10 ou 11 dígitos).'],
        'convênio com 61 caracteres' => [['convenio' => str_repeat('a', 61)], 'O convênio deve ter no máximo 60 caracteres.'],
    ];

    foreach ($recusas as $descricao => [$troca, $mensagem]) {
        $erros = $validador->validar(dadosValidos($troca))->erros();
        afirmarIgual([$mensagem], array_values($erros), "recusa $descricao com a mensagem certa");
        $casos++;
    }

    $novos = $validador->validar(dadosValidos(['convenio' => '  Unimed   Rio ']))->dados();
    afirmarIgual(
        ['1990-05-10', '11987654321', 'Unimed Rio'],
        [$novos['data_nascimento'], $novos['telefone'], $novos['convenio']],
        'normaliza nascimento, telefone (só dígitos) e convênio (espaços)',
    );
    $casos++;
    $semConvenio = dadosValidos();
    unset($semConvenio['convenio']);
    afirmarIgual('', $validador->validar($semConvenio)->dados()['convenio'], 'convênio ausente vira vazio (particular)');
    $casos++;

    // Limites com o relógio fixo em 2026-12-07.
    $aceitos = [
        'nascido hoje' => ['data_nascimento' => '2026-12-07'],
        '130 anos exatos' => ['data_nascimento' => '1896-12-07'],
        'telefone fixo com 10 dígitos' => ['telefone' => '1198765432'],
        'convênio com 60 caracteres' => ['convenio' => str_repeat('a', 60)],
    ];
    foreach ($aceitos as $descricao => $troca) {
        afirmarIgual([], $validador->validar(dadosValidos($troca))->erros(), "aceita $descricao");
        $casos++;
    }

    $naoTexto = $validador->validar(dadosValidos(['nome' => ['Maria']]));
    afirmarIgual('O nome é obrigatório.', $naoTexto->erros()['nome'] ?? '', 'campo que não é texto conta como vazio');
    $casos++;

    $tudoErrado = $validador->validar(['nome' => '', 'cpf' => '', 'rg' => '', 'nome_genitora' => '']);
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'nome_genitora', 'data_nascimento', 'telefone'],
        array_keys($tudoErrado->erros()),
        'devolve um erro por campo obrigatório, todos os seis',
    );
    $casos++;

    return $casos;
}

function testeResultado(): int
{
    $casos = 0;

    $limpo = new ValidationResult(['nome' => 'Maria']);
    afirmarIgual(true, $limpo->valido(), 'resultado sem erro é válido');
    $casos++;

    $comFalha = $limpo->comErro('cpf', 'O CPF é obrigatório.');
    afirmarIgual(true, $limpo->valido(), 'comErro devolve nova instância e não altera a original');
    $casos++;
    afirmarIgual(false, $comFalha->valido(), 'o novo resultado é inválido');
    $casos++;
    afirmarIgual(['nome' => 'Maria'], $comFalha->dados(), 'e preserva os dados normalizados');
    $casos++;

    $segunda = $comFalha->comErro('cpf', 'outra mensagem');
    afirmarIgual(
        'O CPF é obrigatório.',
        $segunda->erros()['cpf'] ?? '',
        'acrescentar erro ao mesmo campo não sobrescreve o primeiro',
    );
    $casos++;

    return $casos;
}
