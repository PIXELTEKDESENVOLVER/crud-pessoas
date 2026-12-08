<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Forma normalizada de um nome, gravada em nome_busca.
 *
 * SQLite e MySQL comparam texto de jeitos diferentes (o SQLite só ignora
 * maiúsculas em ASCII; o MySQL ignora também acentos). Normalizando no PHP,
 * a busca e a ordenação ficam iguais nos dois bancos. A tabela de acentos é
 * explícita de propósito: intl e iconv não se comportam igual em toda imagem.
 */
final class NomeBusca
{
    private const SEM_ACENTO = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];

    public static function de(string $nome): string
    {
        $minusculo = mb_strtolower($nome, 'UTF-8');
        $semAcento = strtr($minusculo, self::SEM_ACENTO);

        return trim(preg_replace('/\s+/u', ' ', $semAcento) ?? $semAcento);
    }
}
