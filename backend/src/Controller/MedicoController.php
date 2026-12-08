<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Medico;
use App\Http\MedicoPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\MedicoService;

/** Camada HTTP de /medicos. */
final class MedicoController
{
    public function __construct(private readonly MedicoService $service)
    {
    }

    public function index(Request $request): Response
    {
        $medicos = array_map(
            static fn (Medico $medico): array => MedicoPresenter::toArray($medico),
            $this->service->listar($request->query('ativos') === '1'),
        );

        return Response::json(['data' => $medicos, 'meta' => ['total' => count($medicos)]]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => MedicoPresenter::toArray($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $medico = $this->service->criar($request->json());

        return Response::json(['data' => MedicoPresenter::toArray($medico)], 201, ['Location' => '/medicos/' . $medico->id()]);
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json(['data' => MedicoPresenter::toArray($this->service->atualizar($id, $request->json()))]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id);

        return Response::noContent();
    }
}
