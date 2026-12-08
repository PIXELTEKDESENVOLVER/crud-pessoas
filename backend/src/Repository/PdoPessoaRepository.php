<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Cpf;
use App\Domain\NomeBusca;
use App\Domain\Pessoa;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use PDO;

/**
 * Persistência de pessoas com PDO. O SQL aqui é portátil (SQLite e MySQL):
 * a ordenação usa nome_busca, normalizado no PHP, e as datas vêm do relógio,
 * nunca de função de data do banco.
 */
final class PdoPessoaRepository implements PessoaRepository
{
    private const COLUMNS = 'id, nome, cpf, rg, nome_genitora, criado_em';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
    ) {
    }

    public function todos(): array
    {
        $statement = $this->pdo->query(
            'SELECT ' . self::COLUMNS . ' FROM pessoas ORDER BY nome_busca, id',
        );

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function buscar(int $id): ?Pessoa
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM pessoas WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function buscarPorCpf(string $cpf): ?Pessoa
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM pessoas WHERE cpf = :cpf');
        $statement->execute(['cpf' => $cpf]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function criar(Pessoa $pessoa): Pessoa
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO pessoas (nome, nome_busca, cpf, rg, nome_genitora, criado_em, atualizado_em)
             VALUES (:nome, :nome_busca, :cpf, :rg, :nome_genitora, :criado_em, :atualizado_em)',
        );

        $agora = $this->carimbo();
        $statement->execute($this->toParameters($pessoa) + ['criado_em' => $agora, 'atualizado_em' => $agora]);

        $id = (int) $this->pdo->lastInsertId();

        // Relê a linha para devolver a pessoa exatamente como ficou gravada.
        return $this->buscar($id) ?? $pessoa->comId($id);
    }

    public function atualizar(Pessoa $pessoa): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE pessoas
                SET nome = :nome,
                    nome_busca = :nome_busca,
                    cpf = :cpf,
                    rg = :rg,
                    nome_genitora = :nome_genitora,
                    atualizado_em = :atualizado_em
              WHERE id = :id',
        );

        $statement->execute(
            $this->toParameters($pessoa) + ['atualizado_em' => $this->carimbo(), 'id' => $pessoa->id()],
        );

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM pessoas WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    private function carimbo(): string
    {
        return RelogioDoSistema::carimboUtc($this->relogio->agora());
    }

    /**
     * @return array<string, string>
     */
    private function toParameters(Pessoa $pessoa): array
    {
        return [
            'nome' => $pessoa->nome(),
            'nome_busca' => NomeBusca::de($pessoa->nome()),
            'cpf' => $pessoa->cpf()->digitos(),
            'rg' => $pessoa->rg(),
            'nome_genitora' => $pessoa->nomeGenitora(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Pessoa
    {
        return new Pessoa(
            (int) $row['id'],
            (string) $row['nome'],
            new Cpf((string) $row['cpf']),
            (string) $row['rg'],
            (string) $row['nome_genitora'],
            isset($row['criado_em']) ? (string) $row['criado_em'] : null,
        );
    }
}
