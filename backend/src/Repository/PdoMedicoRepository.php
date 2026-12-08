<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Medico;
use App\Domain\NomeBusca;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use PDO;

/**
 * Persistência de médicos com PDO, SQL portátil (SQLite e MySQL).
 * `ativo` é gravado como 1/0 e volta como bool.
 */
final class PdoMedicoRepository implements MedicoRepository
{
    private const COLUMNS = 'id, nome, crm_numero, crm_uf, especialidade, ativo, criado_em';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
    ) {
    }

    public function todos(bool $somenteAtivos = false): array
    {
        $filtro = $somenteAtivos ? ' WHERE ativo = 1' : '';
        $statement = $this->pdo->query('SELECT ' . self::COLUMNS . ' FROM medicos' . $filtro . ' ORDER BY nome_busca, id');

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function buscar(int $id): ?Medico
    {
        return $this->umaLinha('id = :id', ['id' => $id]);
    }

    public function buscarPorCrm(string $numero, string $uf): ?Medico
    {
        return $this->umaLinha('crm_numero = :numero AND crm_uf = :uf', ['numero' => $numero, 'uf' => $uf]);
    }

    public function criar(Medico $medico): Medico
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO medicos (nome, nome_busca, crm_numero, crm_uf, especialidade, ativo, criado_em, atualizado_em)
             VALUES (:nome, :nome_busca, :crm_numero, :crm_uf, :especialidade, :ativo, :criado_em, :atualizado_em)',
        );

        $agora = $this->carimbo();
        $statement->execute($this->toParameters($medico) + ['criado_em' => $agora, 'atualizado_em' => $agora]);

        $id = (int) $this->pdo->lastInsertId();

        return $this->buscar($id) ?? $medico->comId($id)->comCriadoEm($agora);
    }

    public function atualizar(Medico $medico): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE medicos
                SET nome = :nome,
                    nome_busca = :nome_busca,
                    crm_numero = :crm_numero,
                    crm_uf = :crm_uf,
                    especialidade = :especialidade,
                    ativo = :ativo,
                    atualizado_em = :atualizado_em
              WHERE id = :id',
        );

        $statement->execute($this->toParameters($medico) + ['atualizado_em' => $this->carimbo(), 'id' => $medico->id()]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM medicos WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * @param array<string, int|string> $parametros
     */
    private function umaLinha(string $condicao, array $parametros): ?Medico
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM medicos WHERE ' . $condicao);
        $statement->execute($parametros);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    private function carimbo(): string
    {
        return RelogioDoSistema::carimboUtc($this->relogio->agora());
    }

    /**
     * @return array<string, int|string>
     */
    private function toParameters(Medico $medico): array
    {
        return [
            'nome' => $medico->nome(),
            'nome_busca' => NomeBusca::de($medico->nome()),
            'crm_numero' => $medico->crmNumero(),
            'crm_uf' => $medico->crmUf(),
            'especialidade' => $medico->especialidade(),
            'ativo' => $medico->ativo() ? 1 : 0,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Medico
    {
        return new Medico(
            (int) $row['id'],
            (string) $row['nome'],
            (string) $row['crm_numero'],
            (string) $row['crm_uf'],
            (string) $row['especialidade'],
            (int) $row['ativo'] === 1,
            (string) $row['criado_em'],
        );
    }
}
