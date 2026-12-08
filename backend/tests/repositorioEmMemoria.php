<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Domain\NomeBusca;
use App\Domain\Paciente;
use App\Repository\PacienteRepository;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;

/**
 * A segunda implementação de PacienteRepository: a mesma coleção, sem SQL.
 *
 * Vive junto dos testes porque é um dublê, e existe para provar que as seis
 * promessas da interface não dependem do banco (cap. 9, LSP). O que copiamos
 * do banco é o que a interface já promete: todos() ordena por nome sem
 * diferenciar maiúsculas nem acentos (id como desempate), cpf é único e a
 * data de cadastro vem do relógio. Sem isso
 * o dublê seria mais permissivo que o original, e um dublê permissivo esconde
 * falha em vez de revelar.
 */
final class PacienteRepositoryEmMemoria implements PacienteRepository
{
    /** @var array<int, Paciente> */
    private array $pacientes = [];

    private int $proximoId = 1;

    public function __construct(private readonly Relogio $relogio)
    {
    }

    public function todos(string $busca = ''): array
    {
        $termo = NomeBusca::de($busca);
        $digitos = preg_replace('/\D+/', '', $busca) ?? '';
        $pacientes = array_values(array_filter(
            $this->pacientes,
            static fn (Paciente $p): bool => $termo === ''
                || str_contains(NomeBusca::de($p->nome()), $termo)
                || ($digitos !== '' && str_contains($p->cpf()->digitos(), $digitos)),
        ));

        usort($pacientes, static function (Paciente $a, Paciente $b): int {
            $porNome = strcmp(NomeBusca::de($a->nome()), NomeBusca::de($b->nome()));

            return $porNome !== 0 ? $porNome : (int) $a->id() <=> (int) $b->id();
        });

        return $pacientes;
    }

    public function buscar(int $id): ?Paciente
    {
        return $this->pacientes[$id] ?? null;
    }

    public function buscarPorCpf(string $cpf): ?Paciente
    {
        foreach ($this->pacientes as $paciente) {
            if ($paciente->cpf()->digitos() === $cpf) {
                return $paciente;
            }
        }

        return null;
    }

    public function criar(Paciente $paciente): Paciente
    {
        $this->recusarCpfRepetido($paciente->cpf()->digitos());

        // Como o PdoPacienteRepository: a data de cadastro vem do relógio.
        $gravada = new Paciente(
            $this->proximoId++,
            $paciente->nome(),
            $paciente->cpf(),
            $paciente->rg(),
            $paciente->nomeGenitora(),
            $paciente->dataNascimento(),
            $paciente->telefone(),
            $paciente->convenio(),
            RelogioDoSistema::carimboUtc($this->relogio->agora()),
        );
        $this->pacientes[(int) $gravada->id()] = $gravada;

        return $gravada;
    }

    public function atualizar(Paciente $paciente): bool
    {
        $id = (int) $paciente->id();

        if (!isset($this->pacientes[$id])) {
            return false;
        }

        $this->recusarCpfRepetido($paciente->cpf()->digitos(), $id);

        // O UPDATE do SQLite não toca em criado_em; o dublê também não.
        $this->pacientes[$id] = new Paciente(
            $id,
            $paciente->nome(),
            $paciente->cpf(),
            $paciente->rg(),
            $paciente->nomeGenitora(),
            $paciente->dataNascimento(),
            $paciente->telefone(),
            $paciente->convenio(),
            $this->pacientes[$id]->criadoEm(),
        );

        return true;
    }

    public function remover(int $id): bool
    {
        if (!isset($this->pacientes[$id])) {
            return false;
        }

        unset($this->pacientes[$id]);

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
            throw new PDOException('UNIQUE constraint failed: pacientes.cpf', 23000);
        }
    }
}
