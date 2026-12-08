<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Service\AutenticacaoService;

/** Camada HTTP de /login e /logout (5.5). */
final class AutenticacaoController
{
    public function __construct(private readonly AutenticacaoService $service)
    {
    }

    public function entrar(Request $request): Response
    {
        $sessao = $this->service->entrar($request->json());
        $usuario = $sessao->usuario;

        return Response::json(['data' => [
            'token' => $sessao->token,
            'expira_em' => $sessao->expiraEm,
            'usuario' => ['id' => $usuario->id(), 'nome' => $usuario->nome(), 'email' => $usuario->email()],
        ]]);
    }

    /** Só chega aqui com token válido: a barreira do Bootstrap já conferiu. */
    public function sair(Request $request): Response
    {
        $this->service->sair((string) $request->bearer());

        return Response::noContent();
    }
}
