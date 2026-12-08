<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Conflito de regra de negócio (vira 409 no ErrorHandler): a operação é
 * válida, mas o estado atual não permite. Ex.: excluir médico com consultas.
 */
final class ConflitoException extends RuntimeException
{
    /**
     * @param array<string, int|string> $detalhes
     */
    public function __construct(
        private readonly string $codigo,
        string $mensagem,
        private readonly array $detalhes = [],
    ) {
        parent::__construct($mensagem);
    }

    public function codigo(): string
    {
        return $this->codigo;
    }

    /**
     * @return array<string, int|string>
     */
    public function detalhes(): array
    {
        return $this->detalhes;
    }
}
