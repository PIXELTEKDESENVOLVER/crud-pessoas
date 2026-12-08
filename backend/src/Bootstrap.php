<?php

declare(strict_types=1);

namespace App;

use App\Config\Config;
use App\Controller\MedicoController;
use App\Controller\PacienteController;
use App\Domain\MedicoValidator;
use App\Database\Connection;
use App\Domain\PacienteValidator;
use App\Http\Cors;
use App\Http\ErrorHandler;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repository\PdoMedicoRepository;
use App\Repository\PdoPacienteRepository;
use App\Repository\SemConsultas;
use App\Service\MedicoService;
use App\Service\PacienteService;
use Throwable;

/**
 * Composition root: monta as dependências e orquestra o ciclo
 * requisição → roteamento → resposta.
 * Mapeamento de erros e rotas ficam em ErrorHandler e Routes.
 */
final class Bootstrap
{
    public function __construct(private readonly ErrorHandler $errorHandler = new ErrorHandler())
    {
    }

    public function handle(): Response
    {
        $request = Request::fromGlobals();
        $corsHeaders = (new Cors(Config::corsAllowedOrigins()))->headersFor($request);

        try {
            $response = $request->method() === 'OPTIONS'
                ? Response::noContent() // resposta ao preflight do navegador
                : $this->router()->dispatch($request);
        } catch (Throwable $exception) {
            $response = $this->errorHandler->toResponse($exception);
        }

        return $response->withHeaders($corsHeaders);
    }

    private function router(): Router
    {
        $router = new Router();

        // A fábrica adia a criação do controller (e da conexão PDO) até que
        // uma rota de /pacientes seja realmente despachada.
        Routes::register(
            $router,
            fn (): PacienteController => new PacienteController($this->pacienteService()),
            fn (): MedicoController => new MedicoController($this->medicoService()),
        );

        return $router;
    }

    private function pacienteService(): PacienteService
    {
        $relogio = Config::relogio();
        $repositorio = new PdoPacienteRepository(Connection::create(Config::banco()), $relogio);

        return new PacienteService($repositorio, new PacienteValidator($relogio));
    }

    private function medicoService(): MedicoService
    {
        $repositorio = new PdoMedicoRepository(Connection::create(Config::banco()), Config::relogio());

        // SemConsultas até a Etapa 4, quando as consultas passam a existir.
        return new MedicoService($repositorio, new MedicoValidator(), new SemConsultas());
    }
}
