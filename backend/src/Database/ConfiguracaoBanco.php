<?php

declare(strict_types=1);

namespace App\Database;

/**
 * Para onde a conexão aponta: SQLite (um arquivo) ou MySQL (host, banco,
 * usuário). Os construtores nomeados deixam claro qual campo vale em cada caso.
 */
final class ConfiguracaoBanco
{
    private function __construct(
        public readonly string $driver,
        public readonly string $caminho = '',
        public readonly string $host = '',
        public readonly int $porta = 0,
        public readonly string $nome = '',
        public readonly string $usuario = '',
        public readonly string $senha = '',
    ) {
    }

    public static function sqlite(string $caminho): self
    {
        return new self('sqlite', caminho: $caminho);
    }

    public static function mysql(string $host, int $porta, string $nome, string $usuario, string $senha): self
    {
        return new self('mysql', host: $host, porta: $porta, nome: $nome, usuario: $usuario, senha: $senha);
    }
}
