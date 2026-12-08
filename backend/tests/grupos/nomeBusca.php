<?php

declare(strict_types=1);

use App\Domain\NomeBusca;

/**
 * O nome usado para buscar e ordenar: minúsculo, sem acento e com espaços
 * simples, para que SQLite e MySQL ordenem igual.
 */
function testeNomeBusca(): int
{
    $casos = 0;

    afirmarIgual('jose da silva', NomeBusca::de('José da Silva'), 'tira acento e caixa');
    $casos++;
    afirmarIgual('alvaro cape', NomeBusca::de('  ÁLVARO   Çapé '), 'maiúsculas acentuadas, ç e espaços repetidos');
    $casos++;
    afirmarIgual("d'avila-nunez", NomeBusca::de("D'Ávila-Ñuñez"), 'mantém apóstrofo e hífen, troca ñ');
    $casos++;
    afirmarIgual('', NomeBusca::de(''), 'nome vazio continua vazio');
    $casos++;

    return $casos;
}
