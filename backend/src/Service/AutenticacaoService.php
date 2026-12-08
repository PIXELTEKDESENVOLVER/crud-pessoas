<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\SessaoAberta;
use App\Domain\Usuario;
use App\Exception\HttpException;
use App\Exception\ValidationException;
use App\Repository\AutenticacaoRepository;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use Closure;

/**
 * Login por token (5.5): o token é aleatório, o banco guarda só o hash
 * SHA-256 dele, e a sessão dura 8 h pelo relógio. Não conhece HTTP: os 401
 * saem como HttpException, que o ErrorHandler já sabe traduzir.
 */
final class AutenticacaoService
{
    public const DURACAO = '+8 hours';

    /**
     * Para e-mail desconhecido: um password_verify contra este hash, com o mesmo custo de uma
     * senha real, para o tempo não entregar quais e-mails existem. Fixo de propósito: gerar
     * um por requisição dobrava o tempo desse caminho (e random_bytes com NUL quebra o bcrypt).
     */
    public const HASH_DE_ESPERA = '$2y$10$hIYvDg5ov.x3mIF19m5bqu6IkXn7DpvlKQfHuTrM5LSRejhwrKIee';

    private readonly Closure $gerarToken;

    public function __construct(
        private readonly AutenticacaoRepository $repositorio,
        private readonly Relogio $relogio,
        ?Closure $gerarToken = null,
    ) {
        $this->gerarToken = $gerarToken ?? static fn (): string => bin2hex(random_bytes(32));
    }

    /** @param array<string, mixed> $dados corpo do POST /login: {"email": "...", "senha": "..."} */
    public function entrar(array $dados): SessaoAberta
    {
        $email = is_string($dados['email'] ?? null) ? mb_strtolower(trim($dados['email'])) : '';
        $senha = is_string($dados['senha'] ?? null) ? $dados['senha'] : '';

        $erros = array_filter([
            'email' => $email === '' ? 'Informe o e-mail.' : null,
            'senha' => $senha === '' ? 'Informe a senha.' : null,
        ]);

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        $usuario = $this->repositorio->buscarPorEmail($email);
        $hash = $usuario?->senhaHash() ?? self::HASH_DE_ESPERA;

        if (!password_verify($senha, $hash) || $usuario === null) {
            throw new HttpException(401, 'credenciais_invalidas', 'E-mail ou senha incorretos.');
        }

        $token = ($this->gerarToken)();
        $expiraEm = RelogioDoSistema::carimboUtc($this->relogio->agora()->modify(self::DURACAO));
        $this->repositorio->criarSessao((int) $usuario->id(), hash('sha256', $token), $expiraEm);

        return new SessaoAberta($token, $expiraEm, $usuario);
    }

    /** O dono do token, ou 401 se não há token, se ele não existe ou se venceu. */
    public function usuarioDoToken(?string $token): Usuario
    {
        $usuario = $token === null || $token === ''
            ? null
            : $this->repositorio->usuarioDaSessao(hash('sha256', $token), RelogioDoSistema::carimboUtc($this->relogio->agora()));

        return $usuario ?? throw new HttpException(401, 'nao_autenticado', 'Faça login para continuar.');
    }

    public function sair(string $token): void
    {
        $this->repositorio->removerSessao(hash('sha256', $token));
    }
}
