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
        'INSERT INTO pacientes (nome, nome_busca, cpf, rg, nome_genitora, data_nascimento, telefone, criado_em, atualizado_em)
         VALUES (:nome, :nome, :cpf, :rg, :mae, :nascimento, :telefone, :data, :data)',
    );
    $linha = ['nome' => 'Ana', 'cpf' => '11144477735', 'rg' => 'MG-1', 'mae' => 'Bia', 'nascimento' => '1990-05-10', 'telefone' => '11987654321', 'data' => '2026-12-07T10:00:00Z'];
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

    // Etapa 2b: tabela da 2a, com nome_busca mas sem as colunas novas.
    $da2a = Connection::create(ConfiguracaoBanco::sqlite(':memory:'));
    $da2a->exec('CREATE TABLE pacientes (id INTEGER PRIMARY KEY, nome TEXT, nome_busca TEXT)');
    $recusa2a = capturar(static fn () => Esquema::aplicar($da2a, 'sqlite'));
    afirmarIgual(
        'Banco de uma versão anterior (faltam colunas em pacientes): apague backend/var/ (local) ou rode docker compose down -v.',
        $recusa2a instanceof RuntimeException ? $recusa2a->getMessage() : get_debug_type($recusa2a),
        'banco da 2a sem as colunas novas é recusado com instrução',
    );
    $casos++;

    // Etapa 3: banco da 2b (pacientes completos, sem medicos) ganha a tabela nova sem perder ninguém.
    $da2b = Connection::create(ConfiguracaoBanco::sqlite(':memory:'));
    Esquema::aplicar($da2b, 'sqlite');
    $da2b->prepare(
        'INSERT INTO pacientes (nome, nome_busca, cpf, rg, nome_genitora, data_nascimento, telefone, criado_em, atualizado_em)
         VALUES (:nome, :nome, :cpf, :rg, :mae, :nascimento, :telefone, :data, :data)',
    )->execute($linha);
    $da2b->exec('DROP TABLE IF EXISTS medicos');
    Esquema::aplicar($da2b, 'sqlite');
    $temMedicos = $da2b->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'medicos'")->fetchColumn();
    afirmarIgual(
        [1, 1],
        [(int) $da2b->query('SELECT COUNT(*) FROM pacientes')->fetchColumn(), (int) $temMedicos],
        'banco da 2b ganha a tabela medicos e mantém os pacientes',
    );
    $casos++;

    // Etapa 4: banco da 3 (pacientes e médicos com linhas, sem consultas) ganha a tabela sem down -v.
    $da3 = $da2b;
    $da3->exec("INSERT INTO medicos (nome, nome_busca, crm_numero, crm_uf, especialidade, ativo, criado_em, atualizado_em)
                VALUES ('Carla', 'carla', '1234', 'SP', 'Cardiologia', 1, '2026-12-07T10:00:00Z', '2026-12-07T10:00:00Z')");
    $da3->exec('DROP TABLE IF EXISTS consultas');
    Esquema::aplicar($da3, 'sqlite');
    afirmarIgual(
        [1, 1, 0],
        [
            (int) $da3->query('SELECT COUNT(*) FROM pacientes')->fetchColumn(),
            (int) $da3->query('SELECT COUNT(*) FROM medicos')->fetchColumn(),
            (int) $da3->query('SELECT COUNT(*) FROM consultas')->fetchColumn(),
        ],
        'banco da 3 ganha a tabela consultas e mantém pacientes e médicos',
    );
    $casos++;

    return $casos;
}
