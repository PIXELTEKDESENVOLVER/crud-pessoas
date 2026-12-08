<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\PainelPresenter;
use App\Http\Response;
use App\Service\PainelService;

/** Camada HTTP de /painel: chama o serviço e monta o JSON. */
final class PainelController
{
    public function __construct(private readonly PainelService $service)
    {
    }

    public function show(): Response
    {
        return Response::json(['data' => PainelPresenter::toArray($this->service->resumo())]);
    }
}
