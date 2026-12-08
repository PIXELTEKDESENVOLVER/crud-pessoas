<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Paciente;
use App\Http\PacientePresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\PacienteService;

/**
 * Camada HTTP: traduz requisição em chamadas de serviço
 * e serviço em resposta JSON.
 */
final class PacienteController
{
    public function __construct(private readonly PacienteService $service)
    {
    }

    public function index(Request $request): Response
    {
        $pacientes = array_map(
            static fn (Paciente $paciente): array => PacientePresenter::toArray($paciente),
            $this->service->listar($request->query('busca') ?? ''),
        );

        return Response::json([
            'data' => $pacientes,
            'meta' => ['total' => count($pacientes)],
        ]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => PacientePresenter::toArray($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $paciente = $this->service->criar($request->json());

        return Response::json(
            ['data' => PacientePresenter::toArray($paciente)],
            201,
            ['Location' => '/pacientes/' . $paciente->id()],
        );
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json(['data' => PacientePresenter::toArray($this->service->atualizar($id, $request->json()))]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id);

        return Response::noContent();
    }
}
