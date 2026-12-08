<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Consulta;
use App\Domain\ConsultaListada;
use App\Domain\ConsultaValidator;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\StatusConsulta;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\ConsultaRepository;
use App\Repository\MedicoRepository;
use App\Repository\PacienteRepository;
use App\Tempo\Relogio;
use RuntimeException;

/**
 * Regras da agenda: marcar sem conflito e mudar o status pelas transições e
 * regras de tempo de 5.2. Não conhece HTTP.
 *
 * O conflito de horário tem duas camadas: aqui a pré-checagem (422 no campo
 * data_hora) e, no banco, os UNIQUE de horario_ativo, para duas requisições
 * ao mesmo tempo (409 horario_conflito, traduzido pelo ErrorHandler).
 */
final class ConsultaService
{
    /** A frase do 409 quando o UNIQUE do banco pega a corrida. */
    public const MENSAGEM_HORARIO_CONFLITO = 'Já existe uma consulta neste horário para este médico ou paciente.';

    public function __construct(
        private readonly ConsultaRepository $consultas,
        private readonly PacienteRepository $pacientes,
        private readonly MedicoRepository $medicos,
        private readonly ConsultaValidator $validator,
        private readonly Relogio $relogio,
    ) {
    }

    /**
     * @return ConsultaListada[]
     */
    public function listar(FiltroConsultas $filtro): array
    {
        return $this->consultas->listar($filtro);
    }

    public function buscar(int $id): ConsultaListada
    {
        return $this->consultas->detalhar($id) ?? throw new NotFoundException('Consulta não encontrada.');
    }

    /**
     * Toda consulta nova nasce agendada; um status no corpo é ignorado.
     *
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): ConsultaListada
    {
        $resultado = $this->validator->validar($dados);
        $erros = $resultado->erros();
        $validados = $resultado->dados();

        if (!isset($erros['paciente_id']) && $this->pacientes->buscar($validados['paciente_id']) === null) {
            $resultado = $resultado->comErro('paciente_id', 'Paciente não encontrado.');
        }

        if (!isset($erros['medico_id'])) {
            $medico = $this->medicos->buscar($validados['medico_id']);

            if ($medico === null) {
                $resultado = $resultado->comErro('medico_id', 'Médico não encontrado.');
            } elseif (!$medico->ativo()) {
                $resultado = $resultado->comErro('medico_id', 'Este médico está inativo e não recebe consultas novas.');
            }
        }

        if (!isset($erros['data_hora'])) {
            $conflito = $this->conflitoDeHorario($validados['medico_id'], $validados['paciente_id'], $validados['data_hora']);

            if ($conflito !== null) {
                $resultado = $resultado->comErro('data_hora', $conflito);
            }
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        $criada = $this->consultas->criar(new Consulta(
            null,
            $validados['paciente_id'],
            $validados['medico_id'],
            $validados['data_hora'],
            StatusConsulta::AGENDADA,
            $validados['observacao'],
        ));

        return $this->detalharGravada((int) $criada->id());
    }

    /**
     * @param array<string, mixed> $dados corpo do PATCH: {"status": "..."}
     */
    public function mudarStatus(int $id, array $dados): ConsultaListada
    {
        $atual = $this->consultas->buscar($id) ?? throw new NotFoundException('Consulta não encontrada.');
        $novo = is_string($dados['status'] ?? null) ? trim($dados['status']) : '';

        if (!StatusConsulta::valido($novo)) {
            throw new ValidationException(['status' => StatusConsulta::MENSAGEM_INVALIDO]);
        }

        if (!StatusConsulta::podeIr($atual->status(), $novo)) {
            throw new ValidationException([
                'status' => sprintf('Uma consulta "%s" não pode passar para "%s".', $atual->status(), $novo),
            ]);
        }

        $bloqueio = StatusConsulta::bloqueioDeTempo($novo, $atual->dataHora(), $this->relogio->agora());

        if ($bloqueio !== null) {
            throw new ValidationException(['status' => $bloqueio]);
        }

        // UPDATE ... WHERE status = :esperado: se outra recepcionista mudou antes, nada muda.
        if (!$this->consultas->mudarStatus($id, $atual->status(), $novo)) {
            throw new ConflitoException('status_alterado', 'A consulta foi alterada por outra pessoa. Recarregue a agenda.');
        }

        return $this->detalharGravada($id);
    }

    /** Se os dois estão ocupados, vale a mensagem do médico. */
    private function conflitoDeHorario(?int $medicoId, ?int $pacienteId, Horario $horario): ?string
    {
        if ($medicoId !== null && $this->consultas->medicoOcupado($medicoId, $horario)) {
            return 'O médico já tem uma consulta neste horário.';
        }

        if ($pacienteId !== null && $this->consultas->pacienteOcupado($pacienteId, $horario)) {
            return 'O paciente já tem uma consulta neste horário.';
        }

        return null;
    }

    private function detalharGravada(int $id): ConsultaListada
    {
        return $this->consultas->detalhar($id) ?? throw new RuntimeException('A consulta gravada não foi encontrada.');
    }
}
