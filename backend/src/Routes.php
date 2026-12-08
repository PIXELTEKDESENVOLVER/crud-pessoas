<?php

declare(strict_types=1);

namespace App;

use App\Controller\AutenticacaoController;
use App\Controller\ConsultaController;
use App\Controller\MedicoController;
use App\Controller\PacienteController;
use App\Controller\PainelController;
use App\Domain\Especialidades;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

/**
 * Tabela de rotas da API.
 * Separada do Bootstrap para que um novo endpoint não exija
 * editar a composição de dependências.
 *
 * O controller entra como fábrica (callable): só é construído quando uma rota
 * de /pacientes casa. /health não abre conexão com o banco; as outras rotas
 * abrem já na checagem do token (Bootstrap), mas caminho inexistente não
 * constrói controller.
 */
final class Routes
{
    /**
     * @param callable(): PacienteController $controller
     * @param callable(): MedicoController $medicos
     * @param callable(): ConsultaController $consultas
     * @param callable(): PainelController $painel
     * @param callable(): AutenticacaoController $autenticacao
     */
    public static function register(
        Router $router,
        callable $controller,
        callable $medicos,
        callable $consultas,
        callable $painel,
        callable $autenticacao,
    ): void
    {
        $router->get('/health', static fn (): Response => Response::json(['status' => 'ok']));

        $router->get('/pacientes', static fn (Request $request): Response => $controller()->index($request));
        $router->post('/pacientes', static fn (Request $request): Response => $controller()->store($request));

        $router->get(
            '/pacientes/{id:int}',
            static fn (Request $request, array $params): Response => $controller()->show((int) $params['id']),
        );
        $router->put(
            '/pacientes/{id:int}',
            static fn (Request $request, array $params): Response => $controller()->update($request, (int) $params['id']),
        );
        $router->delete(
            '/pacientes/{id:int}',
            static fn (Request $request, array $params): Response => $controller()->destroy((int) $params['id']),
        );

        // Lista fixa do domínio: não precisa de banco nem de controller.
        $router->get('/especialidades', static fn (): Response => Response::json(['data' => Especialidades::TODAS]));

        $router->get('/medicos', static fn (Request $request): Response => $medicos()->index($request));
        $router->post('/medicos', static fn (Request $request): Response => $medicos()->store($request));
        $router->get(
            '/medicos/{id:int}',
            static fn (Request $request, array $params): Response => $medicos()->show((int) $params['id']),
        );
        $router->put(
            '/medicos/{id:int}',
            static fn (Request $request, array $params): Response => $medicos()->update($request, (int) $params['id']),
        );
        $router->delete(
            '/medicos/{id:int}',
            static fn (Request $request, array $params): Response => $medicos()->destroy((int) $params['id']),
        );

        // Consulta não tem PUT nem DELETE: só muda de status (cancelar preserva o histórico).
        $router->get('/consultas', static fn (Request $request): Response => $consultas()->index($request));
        $router->post('/consultas', static fn (Request $request): Response => $consultas()->store($request));
        $router->get(
            '/consultas/{id:int}',
            static fn (Request $request, array $params): Response => $consultas()->show((int) $params['id']),
        );
        $router->map(
            'PATCH',
            '/consultas/{id:int}/status',
            static fn (Request $request, array $params): Response => $consultas()->mudarStatus($request, (int) $params['id']),
        );

        $router->get('/painel', static fn (): Response => $painel()->show());

        // Etapa 6. As rotas que não pedem token estão em Bootstrap::ROTAS_ABERTAS.
        $router->post('/login', static fn (Request $request): Response => $autenticacao()->entrar($request));
        $router->post('/logout', static fn (Request $request): Response => $autenticacao()->sair($request));
    }
}
