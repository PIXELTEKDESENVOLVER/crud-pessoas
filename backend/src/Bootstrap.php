<?php

declare(strict_types=1);

namespace App;

use App\Config\Config;
use App\Controller\ConsultaController;
use App\Controller\MedicoController;
use App\Controller\PacienteController;
use App\Controller\PainelController;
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
use App\Repository\PdoConsultaRepository;
use App\Repository\PdoPainelRepository;
use App\Domain\ConsultaValidator;
use App\Service\ConsultaService;
use App\Service\MedicoService;
use App\Service\PacienteService;
use App\Service\PainelService;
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
            fn (): ConsultaController => new ConsultaController($this->consultaService()),
            fn (): PainelController => new PainelController($this->painelService()),
        );

        return $router;
    }

    private function pacienteService(): PacienteService
    {
        $relogio = Config::relogio();
        $pdo = Connection::create(Config::banco());

        return new PacienteService(
            new PdoPacienteRepository($pdo, $relogio),
            new PacienteValidator($relogio),
            new PdoConsultaRepository($pdo, $relogio),
        );
    }

    private function medicoService(): MedicoService
    {
        $relogio = Config::relogio();
        $pdo = Connection::create(Config::banco());

        // As consultas reais respondem aos 409 de exclusão e de desativação.
        return new MedicoService(new PdoMedicoRepository($pdo, $relogio), new MedicoValidator(), new PdoConsultaRepository($pdo, $relogio));
    }

    private function consultaService(): ConsultaService
    {
        $relogio = Config::relogio();
        $pdo = Connection::create(Config::banco());

        return new ConsultaService(
            new PdoConsultaRepository($pdo, $relogio),
            new PdoPacienteRepository($pdo, $relogio),
            new PdoMedicoRepository($pdo, $relogio),
            new ConsultaValidator($relogio),
            $relogio,
        );
    }

    private function painelService(): PainelService
    {
        $relogio = Config::relogio();
        $pdo = Connection::create(Config::banco());

        return new PainelService(new PdoPainelRepository($pdo), new PdoConsultaRepository($pdo, $relogio), $relogio);
    }
}
