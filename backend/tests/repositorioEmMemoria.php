<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Domain\NomeBusca;
use App\Domain\Pessoa;
use App\Repository\PessoaRepository;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;

/**
 * A segunda implementação de PessoaRepository: a mesma coleção, sem SQL.
 *
 * Vive junto dos testes porque é um dublê, e existe para provar que as seis
 * promessas da interface não dependem do banco (cap. 9, LSP). O que copiamos
 * do banco é o que a interface já promete: todos() ordena por nome sem
 * diferenciar maiúsculas nem acentos (id como desempate), cpf é único e a
 * data de cadastro vem do relógio. Sem isso
 * o dublê seria mais permissivo que o original, e um dublê permissivo esconde
 * falha em vez de revelar.
 */
final class PessoaRepositoryEmMemoria implements PessoaRepository
{
    /** @var array<int, Pessoa> */
    private array $pessoas = [];

    private int $proximoId = 1;

    public function __construct(private readonly Relogio $relogio)
    {
    }

    public function todos(): array
    {
        $pessoas = array_values($this->pessoas);

        usort($pessoas, static function (Pessoa $a, Pessoa $b): int {
            $porNome = strcmp(NomeBusca::de($a->nome()), NomeBusca::de($b->nome()));

            return $porNome !== 0 ? $porNome : (int) $a->id() <=> (int) $b->id();
        });

        return $pessoas;
    }

    public function buscar(int $id): ?Pessoa
    {
        return $this->pessoas[$id] ?? null;
    }

    public function buscarPorCpf(string $cpf): ?Pessoa
    {
        foreach ($this->pessoas as $pessoa) {
            if ($pessoa->cpf()->digitos() === $cpf) {
                return $pessoa;
            }
        }

        return null;
    }

    public function criar(Pessoa $pessoa): Pessoa
    {
        $this->recusarCpfRepetido($pessoa->cpf()->digitos());

        // Como o PdoPessoaRepository: a data de cadastro vem do relógio.
        $gravada = new Pessoa(
            $this->proximoId++,
            $pessoa->nome(),
            $pessoa->cpf(),
            $pessoa->rg(),
            $pessoa->nomeGenitora(),
            RelogioDoSistema::carimboUtc($this->relogio->agora()),
        );
        $this->pessoas[(int) $gravada->id()] = $gravada;

        return $gravada;
    }

    public function atualizar(Pessoa $pessoa): bool
    {
        $id = (int) $pessoa->id();

        if (!isset($this->pessoas[$id])) {
            return false;
        }

        $this->recusarCpfRepetido($pessoa->cpf()->digitos(), $id);

        // O UPDATE do SQLite não toca em criado_em; o dublê também não.
        $this->pessoas[$id] = new Pessoa(
            $id,
            $pessoa->nome(),
            $pessoa->cpf(),
            $pessoa->rg(),
            $pessoa->nomeGenitora(),
            $this->pessoas[$id]->criadoEm(),
        );

        return true;
    }

    public function remover(int $id): bool
    {
        if (!isset($this->pessoas[$id])) {
            return false;
        }

        unset($this->pessoas[$id]);

        return true;
    }

    /**
     * A única promessa que não vem da interface, e sim do esquema: cpf UNIQUE.
     * Lança o mesmo tipo de erro do PDO para que o contrato valha nos dois.
     */
    private function recusarCpfRepetido(string $cpf, int $ignorarId = 0): void
    {
        $existente = $this->buscarPorCpf($cpf);

        if ($existente !== null && (int) $existente->id() !== $ignorarId) {
            throw new PDOException('UNIQUE constraint failed: pessoas.cpf', 23000);
        }
    }
}
