<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Cria as tabelas a partir de database/schema.<driver>.sql e confere se o
 * banco não é de uma versão antiga do sistema.
 */
final class Esquema
{
    public static function aplicar(PDO $pdo, string $driver): void
    {
        $arquivo = dirname(__DIR__, 2) . '/database/schema.' . $driver . '.sql';
        $sql = is_file($arquivo) ? file_get_contents($arquivo) : false;

        if ($sql === false) {
            throw new RuntimeException('Esquema não encontrado: ' . $arquivo);
        }

        // Um comando por vez: nem todo driver aceita vários comandos num exec().
        foreach (preg_split('/;\s*$/m', $sql) ?: [] as $comando) {
            if (self::temSql($comando)) {
                $pdo->exec($comando);
            }
        }

        self::verificar($pdo);
    }

    /**
     * CREATE TABLE IF NOT EXISTS não altera uma tabela que já existe. Se o
     * banco veio de antes da Etapa 1a, falta nome_busca: melhor parar aqui
     * com uma instrução do que a API responder 500 depois.
     */
    public static function verificar(PDO $pdo): void
    {
        try {
            $pdo->query('SELECT nome_busca FROM pacientes LIMIT 0');
        } catch (Throwable) {
            throw new RuntimeException(
                'Banco antigo sem a coluna nome_busca: apague backend/var/ (local) ou rode docker compose down -v.',
            );
        }
    }

    private static function temSql(string $comando): bool
    {
        $semComentarios = preg_replace('/^\s*--.*$/m', '', $comando) ?? '';

        return trim($semComentarios) !== '';
    }
}
