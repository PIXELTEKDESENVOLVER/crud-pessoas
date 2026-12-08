<?php

declare(strict_types=1);

namespace App\Tempo;

use DateTimeImmutable;

/**
 * De onde vem "agora". Serviços e repositórios recebem um Relogio em vez de
 * chamar new DateTime(): assim os testes fixam o tempo e não dependem do dia
 * ou da hora em que rodam.
 */
interface Relogio
{
    public function agora(): DateTimeImmutable;
}
