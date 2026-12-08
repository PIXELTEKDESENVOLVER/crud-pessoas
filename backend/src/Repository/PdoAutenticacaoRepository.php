<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Usuario;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use PDO;
use RuntimeException;

/** Usuários e sessões com PDO, SQL igual no SQLite e no MySQL. */
final class PdoAutenticacaoRepository implements AutenticacaoRepository
{
    private const COLUNAS = 'u.id, u.nome, u.email, u.senha_hash';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
    ) {
    }

    public function criarUsuario(Usuario $usuario): Usuario
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO usuarios (nome, email, senha_hash, criado_em) VALUES (:nome, :email, :senha_hash, :criado_em)',
        );
        $statement->execute([
            'nome' => $usuario->nome(),
            'email' => $usuario->email(),
            'senha_hash' => $usuario->senhaHash(),
            'criado_em' => RelogioDoSistema::carimboUtc($this->relogio->agora()),
        ]);

        return $this->buscarPorEmail($usuario->email()) ?? throw new RuntimeException('O usuário gravado não foi encontrado.');
    }

    public function buscarPorEmail(string $email): ?Usuario
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUNAS . ' FROM usuarios u WHERE u.email = :email');
        $statement->execute(['email' => $email]);
        $linha = $statement->fetch();

        return $linha === false ? null : self::hidratar($linha);
    }

    public function contarUsuarios(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    }

    public function criarSessao(int $usuarioId, string $tokenHash, string $expiraEm): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO sessoes (usuario_id, token_hash, expira_em, criado_em) VALUES (:usuario_id, :token_hash, :expira_em, :criado_em)',
        );
        $statement->execute([
            'usuario_id' => $usuarioId,
            'token_hash' => $tokenHash,
            'expira_em' => $expiraEm,
            'criado_em' => RelogioDoSistema::carimboUtc($this->relogio->agora()),
        ]);
    }

    public function usuarioDaSessao(string $tokenHash, string $agoraUtc): ?Usuario
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::COLUNAS . '
               FROM sessoes s
               JOIN usuarios u ON u.id = s.usuario_id
              WHERE s.token_hash = :token_hash AND s.expira_em > :agora',
        );
        $statement->execute(['token_hash' => $tokenHash, 'agora' => $agoraUtc]);
        $linha = $statement->fetch();

        return $linha === false ? null : self::hidratar($linha);
    }

    public function removerSessao(string $tokenHash): void
    {
        $this->pdo->prepare('DELETE FROM sessoes WHERE token_hash = :token_hash')->execute(['token_hash' => $tokenHash]);
    }

    /** @param array<string, mixed> $linha */
    private static function hidratar(array $linha): Usuario
    {
        return new Usuario((int) $linha['id'], (string) $linha['nome'], (string) $linha['email'], (string) $linha['senha_hash']);
    }
}
