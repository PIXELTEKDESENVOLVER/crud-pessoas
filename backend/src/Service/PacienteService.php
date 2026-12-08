<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Cpf;
use App\Domain\Paciente;
use App\Domain\PacienteValidatorInterface;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\ConsultasDoPaciente;
use App\Repository\PacienteRepository;

/**
 * Regras de negócio do cadastro de pacientes.
 * Não conhece HTTP (não lê $_POST, não monta JSON).
 */
final class PacienteService
{
    /** Mesma frase no 422 (pré-checagem) e no 409 (UNIQUE do banco). */
    public const MENSAGEM_CPF_DUPLICADO = 'Já existe um paciente cadastrado com este CPF.';

    public function __construct(
        private readonly PacienteRepository $repository,
        private readonly PacienteValidatorInterface $validator,
        private readonly ConsultasDoPaciente $consultas,
    ) {
    }

    /**
     * @return Paciente[]
     */
    public function listar(string $busca = ''): array
    {
        return $this->repository->todos($busca);
    }

    public function buscar(int $id): Paciente
    {
        $paciente = $this->repository->buscar($id);

        if ($paciente === null) {
            throw new NotFoundException('Paciente não encontrado.');
        }

        return $paciente;
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): Paciente
    {
        $validados = $this->validar($dados, null);

        return $this->repository->criar($this->montar(null, $validados));
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function atualizar(int $id, array $dados): Paciente
    {
        // 404 antes de validar: recurso inexistente é o erro mais específico.
        $atual = $this->buscar($id);

        // A data de cadastro não muda na edição: vem do registro atual.
        $paciente = $this->montar($id, $this->validar($dados, $id), $atual->criadoEm());

        // O retorno bool cobre a corrida entre a leitura acima e a escrita.
        if (!$this->repository->atualizar($paciente)) {
            throw new NotFoundException('Paciente não encontrado.');
        }

        return $paciente;
    }

    public function remover(int $id): void
    {
        $this->buscar($id);

        // Checa antes para devolver o código certo; a chave estrangeira RESTRICT
        // é a rede de segurança (no banco ela viraria um integrity_conflict genérico).
        if ($this->consultas->contarDoPaciente($id) > 0) {
            throw new ConflitoException(
                'paciente_com_consultas',
                'Este paciente tem consultas registradas e não pode ser excluído.',
            );
        }

        if (!$this->repository->remover($id)) {
            throw new NotFoundException('Paciente não encontrado.');
        }
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, string>
     */
    private function validar(array $dados, ?int $idIgnorado): array
    {
        $resultado = $this->validator->validar($dados);

        // O CPF só pode ser comparado quando o próprio campo passou na validação
        // (assim o valor normalizado existe). Erros nos outros campos não impedem
        // a checagem: o usuário vê os dois problemas na mesma resposta.
        if (!isset($resultado->erros()['cpf']) && $this->cpfPertenceAOutroPaciente($resultado->dados()['cpf'], $idIgnorado)) {
            $resultado = $resultado->comErro('cpf', self::MENSAGEM_CPF_DUPLICADO);
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        return $resultado->dados();
    }

    private function cpfPertenceAOutroPaciente(string $cpf, ?int $idIgnorado): bool
    {
        $encontrada = $this->repository->buscarPorCpf($cpf);

        return $encontrada !== null && $encontrada->id() !== $idIgnorado;
    }

    /**
     * @param array<string, string> $dados
     */
    private function montar(?int $id, array $dados, ?string $criadoEm = null): Paciente
    {
        return new Paciente(
            $id,
            $dados['nome'],
            new Cpf($dados['cpf']),
            $dados['rg'],
            $dados['nome_genitora'],
            $dados['data_nascimento'],
            $dados['telefone'],
            $dados['convenio'],
            $criadoEm,
        );
    }
}
