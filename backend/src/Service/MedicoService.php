<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Medico;
use App\Domain\MedicoValidator;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\ConsultasDoMedico;
use App\Repository\MedicoRepository;

/**
 * Regras do cadastro de médicos: CRM único por UF, ativo/inativo e os
 * conflitos com consultas. Não conhece HTTP.
 */
final class MedicoService
{
    /** Mesma frase no 422 (pré-checagem) e no 409 (UNIQUE do banco). */
    public const MENSAGEM_CRM_DUPLICADO = 'Já existe um médico com este CRM nesta UF.';

    public function __construct(
        private readonly MedicoRepository $repository,
        private readonly MedicoValidator $validator,
        private readonly ConsultasDoMedico $consultas,
    ) {
    }

    /**
     * @return Medico[]
     */
    public function listar(bool $somenteAtivos = false): array
    {
        return $this->repository->todos($somenteAtivos);
    }

    public function buscar(int $id): Medico
    {
        return $this->repository->buscar($id) ?? throw new NotFoundException('Médico não encontrado.');
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): Medico
    {
        $validados = $this->validar($dados, null);

        return $this->repository->criar($this->montar(null, $validados, $validados['ativo'] ?? true));
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function atualizar(int $id, array $dados): Medico
    {
        $atual = $this->buscar($id);
        $validados = $this->validar($dados, $id);
        $ativo = $validados['ativo'] ?? $atual->ativo();

        // Só a passagem ativo → inativo pergunta pelas consultas pendentes.
        if ($atual->ativo() && !$ativo) {
            $pendentes = $this->consultas->contarPendentes($id);

            if ($pendentes > 0) {
                throw new ConflitoException(
                    'medico_com_consultas_pendentes',
                    sprintf(
                        'Este médico tem %d consulta(s) futura(s) agendada(s) ou confirmada(s). Cancele-as antes de desativar.',
                        $pendentes,
                    ),
                    ['pendentes' => $pendentes],
                );
            }
        }

        $medico = $this->montar($id, $validados, $ativo, $atual->criadoEm());

        if (!$this->repository->atualizar($medico)) {
            throw new NotFoundException('Médico não encontrado.');
        }

        return $medico;
    }

    public function remover(int $id): void
    {
        $this->buscar($id);

        // Checa antes no serviço para devolver o código certo; a chave
        // estrangeira da Etapa 4 é só a rede de segurança.
        if ($this->consultas->contarTodas($id) > 0) {
            throw new ConflitoException(
                'medico_com_consultas',
                'Este médico tem consultas registradas e não pode ser excluído. Desative o cadastro.',
            );
        }

        if (!$this->repository->remover($id)) {
            throw new NotFoundException('Médico não encontrado.');
        }
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, ?int $idIgnorado): array
    {
        $resultado = $this->validator->validar($dados);
        $erros = $resultado->erros();
        $validados = $resultado->dados();

        if (!isset($erros['crm_numero']) && !isset($erros['crm_uf'])) {
            $dono = $this->repository->buscarPorCrm($validados['crm_numero'], $validados['crm_uf']);

            if ($dono !== null && $dono->id() !== $idIgnorado) {
                $resultado = $resultado->comErro('crm_numero', self::MENSAGEM_CRM_DUPLICADO);
            }
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        return $validados;
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function montar(?int $id, array $dados, bool $ativo, ?string $criadoEm = null): Medico
    {
        return new Medico($id, $dados['nome'], $dados['crm_numero'], $dados['crm_uf'], $dados['especialidade'], $ativo, $criadoEm);
    }
}
