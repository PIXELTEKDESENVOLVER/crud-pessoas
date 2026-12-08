<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\ConfiguracaoBanco;
use App\Database\Connection;
use App\Tempo\RelogioDoSistema;

/**
 * Variáveis de ambiente → banco e relógio. Cada caso arma o ambiente com
 * putenv e o desfaz no fim, para não vazar para os outros grupos.
 */
function comAmbiente(array $variaveis, callable $acao): mixed
{
    $nomes = ['DB_DRIVER', 'DB_PATH', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'APP_ENV', 'RELOGIO_FIXO'];
    $antes = [];

    foreach ($nomes as $nome) {
        $antes[$nome] = getenv($nome);
        putenv($nome);
    }

    foreach ($variaveis as $nome => $valor) {
        putenv("$nome=$valor");
    }

    try {
        return $acao();
    } finally {
        foreach ($antes as $nome => $valor) {
            putenv($valor === false ? $nome : "$nome=$valor");
        }
    }
}

function testeConfiguracao(): int
{
    $casos = 0;

    $padrao = comAmbiente([], static fn (): ConfiguracaoBanco => Config::banco());
    afirmarIgual('sqlite', $padrao->driver, 'sem DB_DRIVER o banco é SQLite');
    $casos++;
    afirmar(
        'e o arquivo padrão é var/clinica.sqlite',
        str_ends_with(str_replace('\\', '/', $padrao->caminho), 'var/clinica.sqlite'),
        'recebi ' . $padrao->caminho,
    );
    $casos++;

    $mysql = comAmbiente(
        ['DB_DRIVER' => 'mysql', 'DB_HOST' => 'db', 'DB_NAME' => 'clinica', 'DB_USER' => 'u', 'DB_PASSWORD' => 's'],
        static fn (): ConfiguracaoBanco => Config::banco(),
    );
    afirmarIgual(
        ['mysql', 'db', 3306, 'clinica', 'u', 's'],
        [$mysql->driver, $mysql->host, $mysql->porta, $mysql->nome, $mysql->usuario, $mysql->senha],
        'DB_DRIVER=mysql lê host, nome, usuário e senha (porta padrão 3306)',
    );
    $casos++;

    $erro = comAmbiente(['DB_DRIVER' => 'oracle'], static fn () => capturar(static fn () => Config::banco()));
    afirmar('driver desconhecido é recusado', $erro instanceof InvalidArgumentException, 'recebi ' . get_debug_type($erro));
    $casos++;

    $fixo = comAmbiente(
        ['APP_ENV' => 'teste', 'RELOGIO_FIXO' => '2026-12-07 10:00'],
        static fn () => Config::relogio()->agora()->format('Y-m-d H:i'),
    );
    afirmarIgual('2026-12-07 10:00', $fixo, 'em APP_ENV=teste o RELOGIO_FIXO prende o tempo');
    $casos++;

    $ignorado = comAmbiente(['RELOGIO_FIXO' => '2026-12-07 10:00'], static fn () => Config::relogio());
    afirmar('fora de APP_ENV=teste o RELOGIO_FIXO é ignorado', $ignorado instanceof RelogioDoSistema);
    $casos++;

    $pdo = Connection::create(ConfiguracaoBanco::sqlite(':memory:'));
    afirmarIgual(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn(), 'a conexão SQLite liga as chaves estrangeiras');
    $casos++;

    return $casos;
}
