<?php

declare(strict_types=1);

namespace App\Database;

use InvalidArgumentException;
use PDO;

/**
 * Único lugar do app com new PDO. Recebe a configuração já resolvida e
 * devolve a conexão do driver pedido, com as mesmas opções nos dois.
 */
final class Connection
{
    private const OPCOES = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    public static function create(ConfiguracaoBanco $config): PDO
    {
        return match ($config->driver) {
            'sqlite' => self::sqlite($config),
            'mysql' => self::mysql($config),
            default => throw new InvalidArgumentException('DB_DRIVER desconhecido: ' . $config->driver . '.'),
        };
    }

    private static function sqlite(ConfiguracaoBanco $config): PDO
    {
        $pdo = new PDO('sqlite:' . $config->caminho, null, null, self::OPCOES);

        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private static function mysql(ConfiguracaoBanco $config): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config->host,
            $config->porta,
            $config->nome,
        );

        // FOUND_ROWS: rowCount() de um UPDATE conta linhas encontradas, não só
        // as alteradas, como no SQLite; senão salvar sem mudanças viraria 404.
        $pdo = new PDO(
            $dsn,
            $config->usuario,
            $config->senha,
            self::OPCOES + [PDO::MYSQL_ATTR_FOUND_ROWS => true],
        );

        // Modo estrito: valor inválido vira erro em vez de ser "ajeitado" em silêncio.
        $pdo->exec(
            "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'",
        );

        return $pdo;
    }
}
