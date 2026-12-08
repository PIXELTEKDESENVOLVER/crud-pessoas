<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\ConsultaListada;
use App\Domain\FiltroConsultas;
use App\Http\ConsultaPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\ConsultaService;

/** Camada HTTP de /consultas: lê a requisição, chama o serviço, monta o JSON. */
final class ConsultaController
{
    public function __construct(private readonly ConsultaService $service)
    {
    }

    public function index(Request $request): Response
    {
        $filtro = FiltroConsultas::daQuery([
            'data' => $request->query('data'),
            'medico_id' => $request->query('medico_id'),
            'paciente_id' => $request->query('paciente_id'),
            'status' => $request->query('status'),
        ]);

        $consultas = array_map(
            static fn (ConsultaListada $consulta): array => ConsultaPresenter::toArray($consulta),
            $this->service->listar($filtro),
        );

        return Response::json(['data' => $consultas, 'meta' => ['total' => count($consultas)]]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => ConsultaPresenter::toArray($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $consulta = $this->service->criar($request->json());

        return Response::json(
            ['data' => ConsultaPresenter::toArray($consulta)],
            201,
            ['Location' => '/consultas/' . $consulta->consulta->id()],
        );
    }

    public function mudarStatus(Request $request, int $id): Response
    {
        return Response::json(['data' => ConsultaPresenter::toArray($this->service->mudarStatus($id, $request->json()))]);
    }
}
