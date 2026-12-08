<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\Connection;
use App\Database\Esquema;

require dirname(__DIR__) . '/src/autoload.php';

/**
 * Cria as tabelas do banco configurado (DB_DRIVER). Roda na subida do
 * container e no iniciar.ps1. No MySQL tenta de novo por até ~30 s, porque o
 * servidor pode ainda estar terminando de subir.
 */

$config = Config::banco();

if ($config->driver === 'sqlite') {
    $pasta = dirname($config->caminho);

    if (!is_dir($pasta) && !mkdir($pasta, 0775, true) && !is_dir($pasta)) {
        fwrite(STDERR, "[init-db] Não foi possível criar o diretório: $pasta" . PHP_EOL);
        exit(1);
    }
}

// Só o MySQL (outro contêiner) pode demorar a subir; SQLite falha de cara.
$tentativas = $config->driver === 'mysql' ? 15 : 1;

for ($tentativa = 1; ; $tentativa++) {
    try {
        $pdo = Connection::create($config);
        break;
    } catch (PDOException $erro) {
        if ($tentativa >= $tentativas) {
            fwrite(STDERR, '[init-db] Banco indisponível: ' . $erro->getMessage() . PHP_EOL);
            exit(1);
        }

        fwrite(STDERR, "[init-db] Aguardando o banco ($tentativa/$tentativas)..." . PHP_EOL);
        sleep(2);
    }
}

try {
    Esquema::aplicar($pdo, $config->driver);
} catch (Throwable $erro) {
    fwrite(STDERR, '[init-db] ' . $erro->getMessage() . PHP_EOL);
    exit(1);
}

$destino = $config->driver === 'sqlite' ? $config->caminho : "{$config->host}/{$config->nome}";
fwrite(STDOUT, "[init-db] Banco pronto ({$config->driver}): $destino" . PHP_EOL);
