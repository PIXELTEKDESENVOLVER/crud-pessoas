<?php

declare(strict_types=1);

use App\Database\ConfiguracaoBanco;
use App\Database\Connection;
use App\Database\Esquema;

/**
 * O esquema aplicado num SQLite em memória: idempotente, com CPF único, e
 * recusando com mensagem clara um banco antigo (sem nome_busca).
 */
function testeEsquema(): int
{
    $casos = 0;
    $pdo = Connection::create(ConfiguracaoBanco::sqlite(':memory:'));

    Esquema::aplicar($pdo, 'sqlite');
    Esquema::aplicar($pdo, 'sqlite');
    afirmar('aplicar duas vezes não dá erro (idempotente)', true);
    $casos++;

    $inserir = $pdo->prepare(
        'INSERT INTO pacientes (nome, nome_busca, cpf, rg, nome_genitora, criado_em, atualizado_em)
         VALUES (:nome, :nome, :cpf, :rg, :mae, :data, :data)',
    );
    $linha = ['nome' => 'Ana', 'cpf' => '11144477735', 'rg' => 'MG-1', 'mae' => 'Bia', 'data' => '2026-12-07T10:00:00Z'];
    $inserir->execute($linha);
    $erro = capturar(static fn () => $inserir->execute($linha));
    afirmar(
        'CPF repetido é recusado pelo UNIQUE, com cpf na mensagem',
        $erro instanceof PDOException
            && (string) $erro->getCode() === '23000'
            && str_contains(strtolower($erro->getMessage()), 'cpf'),
        'recebi ' . ($erro instanceof Throwable ? $erro->getMessage() : get_debug_type($erro)),
    );
    $casos++;

    $antigo = Connection::create(ConfiguracaoBanco::sqlite(':memory:'));
    $antigo->exec('CREATE TABLE pacientes (id INTEGER PRIMARY KEY, nome TEXT)');
    $recusa = capturar(static fn () => Esquema::verificar($antigo));
    afirmar(
        'banco antigo sem nome_busca é recusado com instrução de apagar backend/var/',
        $recusa instanceof RuntimeException && str_contains($recusa->getMessage(), 'apague backend/var/'),
        'recebi ' . ($recusa instanceof Throwable ? $recusa->getMessage() : get_debug_type($recusa)),
    );
    $casos++;

    return $casos;
}
