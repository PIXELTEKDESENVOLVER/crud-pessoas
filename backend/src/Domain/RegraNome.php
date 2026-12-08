<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Regra de nome de pessoa, a mesma para paciente, genitora e médico:
 * 3 a 120 caracteres, começa com letra, depois letras, espaço, apóstrofo, ponto ou hífen.
 */
final class RegraNome
{
    public const MINIMO = 3;
    public const MAXIMO = 120;

    /** Devolve a mensagem de erro ou null. `$rotulo` entra na frase: "O nome é obrigatório." */
    public static function validar(string $nome, string $rotulo): ?string
    {
        if ($nome === '') {
            return sprintf('O %s é obrigatório.', $rotulo);
        }

        if (mb_strlen($nome) < self::MINIMO) {
            return sprintf('O %s deve ter no mínimo %d caracteres.', $rotulo, self::MINIMO);
        }

        if (mb_strlen($nome) > self::MAXIMO) {
            return sprintf('O %s deve ter no máximo %d caracteres.', $rotulo, self::MAXIMO);
        }

        if (preg_match("/^[\p{L}][\p{L} '.-]*$/u", $nome) !== 1) {
            return sprintf('O %s contém caracteres inválidos.', $rotulo);
        }

        return null;
    }
}
