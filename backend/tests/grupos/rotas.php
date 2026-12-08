<?php

declare(strict_types=1);

use App\Exception\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Routes;

/**
 * O roteador e a tabela de rotas, sem servidor HTTP.
 *
 * Dois pontos fixados aqui: (1) {id:int} recusa valor não numérico antes de
 * qualquer consulta; (2) o controller é uma fábrica, então /health e 404 não
 * constroem o controller nem abrem conexão com o banco.
 */

function pedidoDeTeste(string $metodo, string $caminho): Request
{
    $_SERVER['REQUEST_METHOD'] = $metodo;
    $_SERVER['REQUEST_URI'] = $caminho;
    $_SERVER['CONTENT_TYPE'] = 'application/json';

    return Request::fromGlobals();
}

function testeRotas(): int
{
    $casos = 0;
    $construcoes = 0;

    $router = new Router();

    $construcoesDeMedico = 0;
    $construcoesDeConsulta = 0;
    $construcoesDePainel = 0;
    $construcoesDeAutenticacao = 0;

    Routes::register(
        $router,
        static function () use (&$construcoes): never {
            $construcoes++;

            throw new RuntimeException('a fábrica não deveria ser chamada');
        },
        static function () use (&$construcoesDeMedico): never {
            $construcoesDeMedico++;

            throw new LogicException('fábrica de médico chamada');
        },
        static function () use (&$construcoesDeConsulta): never {
            $construcoesDeConsulta++;

            throw new DomainException('fábrica de consulta chamada');
        },
        static function () use (&$construcoesDePainel): never {
            $construcoesDePainel++;

            throw new UnexpectedValueException('fábrica do painel chamada');
        },
        static function () use (&$construcoesDeAutenticacao): never {
            $construcoesDeAutenticacao++;

            throw new OverflowException('fábrica de autenticação chamada');
        },
    );

    // Etapa 4: as quatro rotas de consulta usam a sua fábrica; PATCH só em /status.
    foreach ([['GET', '/consultas?data=2026-12-07'], ['POST', '/consultas'], ['GET', '/consultas/7'], ['PATCH', '/consultas/7/status']] as [$metodo, $caminho]) {
        afirmar(
            "$metodo $caminho chama a fábrica de consulta",
            capturar(static fn (): Response => $router->dispatch(pedidoDeTeste($metodo, $caminho))) instanceof DomainException,
        );
        $casos++;
    }
    afirmarIgual(4, $construcoesDeConsulta, 'uma construção por requisição de consulta');
    $casos++;

    foreach ([['PATCH', '/consultas/7'], ['DELETE', '/consultas/7']] as [$metodo, $caminho]) {
        $naoPermitido = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste($metodo, $caminho)));
        afirmarIgual(
            ['GET'],
            $naoPermitido instanceof App\Exception\MethodNotAllowedException ? $naoPermitido->allowedMethods() : get_debug_type($naoPermitido),
            "$metodo $caminho dá 405 com Allow: GET",
        );
        $casos++;
    }

    // Etapa 3: /especialidades é lista fixa (sem banco); /medicos usa a sua fábrica.
    $especialidades = $router->dispatch(pedidoDeTeste('GET', '/especialidades'));
    afirmarIgual([200, 8], [$especialidades->status, count($especialidades->body['data'] ?? [])], '/especialidades responde as 8');
    $casos++;
    afirmarIgual(0, $construcoesDeMedico, '/especialidades não constrói controller nem abre PDO');
    $casos++;
    $medicoAbc = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/medicos/abc')));
    afirmar(
        '/medicos/abc não casa com {id:int}',
        $medicoAbc instanceof HttpException && $medicoAbc->status() === 404,
        'recebi ' . $medicoAbc::class,
    );
    $casos++;
    afirmar(
        'GET /medicos chama a fábrica de médico',
        capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/medicos?ativos=1'))) instanceof LogicException
            && $construcoesDeMedico === 1,
    );
    $casos++;

    $health = $router->dispatch(pedidoDeTeste('GET', '/health'));
    afirmarIgual(200, $health->status, '/health responde 200');
    $casos++;
    afirmarIgual(0, $construcoes, '/health não constrói o controller nem abre PDO');
    $casos++;
    afirmarIgual(0, $construcoesDePainel, 'nem /health nem as outras rotas constroem o painel');
    $casos++;

    // Etapa 5: GET /painel usa a sua fábrica, uma vez; outro verbo dá 405.
    afirmar(
        'GET /painel chama a fábrica do painel',
        capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/painel'))) instanceof UnexpectedValueException
            && $construcoesDePainel === 1,
    );
    $casos++;
    $postPainel = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('POST', '/painel')));
    afirmarIgual(
        ['GET'],
        $postPainel instanceof App\Exception\MethodNotAllowedException ? $postPainel->allowedMethods() : get_debug_type($postPainel),
        'POST /painel dá 405 com Allow: GET',
    );
    $casos++;

    // Etapa 6: /login e /logout só aceitam POST e usam a fábrica de autenticação.
    foreach (['/login', '/logout'] as $caminho) {
        afirmar(
            "POST $caminho chama a fábrica de autenticação",
            capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('POST', $caminho))) instanceof OverflowException,
        );
        $casos++;
    }
    afirmarIgual(2, $construcoesDeAutenticacao, 'uma construção por requisição de login ou logout');
    $getLogin = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/login')));
    afirmarIgual(
        ['POST'],
        $getLogin instanceof App\Exception\MethodNotAllowedException ? $getLogin->allowedMethods() : get_debug_type($getLogin),
        'GET /login dá 405 com Allow: POST',
    );
    $casos += 2;

    $ausente = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/pacientes/abc')));
    afirmar(
        'id não numérico não casa com {id:int}',
        $ausente instanceof HttpException
            && $ausente->status() === 404
            && $ausente->errorCode() === 'route_not_found',
        'recebi ' . $ausente::class,
    );
    $casos++;
    afirmarIgual(0, $construcoes, 'e o controller segue sem ser construído');
    $casos++;

    $disparou = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/pacientes')));
    afirmar(
        'a fábrica é chamada quando a rota casa',
        $disparou instanceof RuntimeException,
        'recebi ' . $disparou::class,
    );
    $casos++;
    afirmarIgual(1, $construcoes, 'uma única vez por requisição');
    $casos++;

    $tipoInvalido = capturar(static function (): void {
        (new Router())->get('/x/{id:uuid}', static fn (): Response => Response::json([]));
    });
    afirmar(
        'tipo de parâmetro desconhecido falha no registro da rota',
        $tipoInvalido instanceof InvalidArgumentException,
        'recebi ' . $tipoInvalido::class,
    );
    $casos++;

    // Etapa 2b: a query string é lida à parte; o caminho continua sem ela.
    $comBusca = pedidoDeTeste('GET', '/pacientes?busca=jos%C3%A9&x=1');
    afirmarIgual(['/pacientes', 'josé'], [$comBusca->path(), $comBusca->query('busca')], 'query decodificada e caminho limpo');
    $casos++;
    afirmarIgual(null, pedidoDeTeste('GET', '/pacientes')->query('busca'), 'parâmetro ausente é null');
    $casos++;
    afirmarIgual(null, pedidoDeTeste('GET', '/pacientes?busca[]=a')->query('busca'), 'parâmetro em forma de lista é ignorado');
    $casos++;

    unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['CONTENT_TYPE']);

    return $casos;
}
