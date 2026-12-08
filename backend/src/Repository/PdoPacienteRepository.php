<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Cpf;
use App\Domain\NomeBusca;
use App\Domain\Paciente;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use PDO;

/**
 * Persistência de pacientes com PDO. O SQL aqui é portátil (SQLite e MySQL):
 * a ordenação usa nome_busca, normalizado no PHP, e as datas vêm do relógio,
 * nunca de função de data do banco.
 */
final class PdoPacienteRepository implements PacienteRepository
{
    private const COLUMNS = 'id, nome, cpf, rg, nome_genitora, data_nascimento, telefone, convenio, criado_em';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
    ) {
    }

    public function todos(string $busca = ''): array
    {
        $termo = NomeBusca::de($busca);

        if ($termo === '') {
            $statement = $this->pdo->query('SELECT ' . self::COLUMNS . ' FROM pacientes ORDER BY nome_busca, id');

            return array_map([$this, 'hydrate'], $statement->fetchAll());
        }

        // LIKE com ESCAPE '!': %, _ e ! digitados são texto, não curinga (igual no SQLite e no MySQL).
        $filtro = "nome_busca LIKE :nome ESCAPE '!'";
        $parametros = ['nome' => '%' . self::escaparLike($termo) . '%'];
        $digitos = preg_replace('/\D+/', '', $busca) ?? '';

        if ($digitos !== '') {
            $filtro .= " OR cpf LIKE :cpf ESCAPE '!'";
            $parametros['cpf'] = '%' . $digitos . '%';
        }

        $statement = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM pacientes WHERE ' . $filtro . ' ORDER BY nome_busca, id',
        );
        $statement->execute($parametros);

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    private static function escaparLike(string $texto): string
    {
        return strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    public function buscar(int $id): ?Paciente
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM pacientes WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function buscarPorCpf(string $cpf): ?Paciente
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM pacientes WHERE cpf = :cpf');
        $statement->execute(['cpf' => $cpf]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function criar(Paciente $paciente): Paciente
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO pacientes (nome, nome_busca, cpf, rg, nome_genitora, data_nascimento, telefone, convenio,
                                    criado_em, atualizado_em)
             VALUES (:nome, :nome_busca, :cpf, :rg, :nome_genitora, :data_nascimento, :telefone, :convenio,
                     :criado_em, :atualizado_em)',
        );

        $agora = $this->carimbo();
        $statement->execute($this->toParameters($paciente) + ['criado_em' => $agora, 'atualizado_em' => $agora]);

        $id = (int) $this->pdo->lastInsertId();

        // Relê a linha para devolver o paciente exatamente como ficou gravado.
        return $this->buscar($id) ?? $paciente->comId($id);
    }

    public function atualizar(Paciente $paciente): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE pacientes
                SET nome = :nome,
                    nome_busca = :nome_busca,
                    cpf = :cpf,
                    rg = :rg,
                    nome_genitora = :nome_genitora,
                    data_nascimento = :data_nascimento,
                    telefone = :telefone,
                    convenio = :convenio,
                    atualizado_em = :atualizado_em
              WHERE id = :id',
        );

        $statement->execute(
            $this->toParameters($paciente) + ['atualizado_em' => $this->carimbo(), 'id' => $paciente->id()],
        );

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM pacientes WHERE id = :id');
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
    private function toParameters(Paciente $paciente): array
    {
        return [
            'nome' => $paciente->nome(),
            'nome_busca' => NomeBusca::de($paciente->nome()),
            'cpf' => $paciente->cpf()->digitos(),
            'rg' => $paciente->rg(),
            'nome_genitora' => $paciente->nomeGenitora(),
            'data_nascimento' => $paciente->dataNascimento(),
            'telefone' => $paciente->telefone(),
            'convenio' => $paciente->convenio(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Paciente
    {
        return new Paciente(
            (int) $row['id'],
            (string) $row['nome'],
            new Cpf((string) $row['cpf']),
            (string) $row['rg'],
            (string) $row['nome_genitora'],
            // DATE do MySQL e TEXT do SQLite chegam os dois como 'Y-m-d'.
            substr((string) $row['data_nascimento'], 0, 10),
            (string) $row['telefone'],
            (string) $row['convenio'],
            isset($row['criado_em']) ? (string) $row['criado_em'] : null,
        );
    }
}
