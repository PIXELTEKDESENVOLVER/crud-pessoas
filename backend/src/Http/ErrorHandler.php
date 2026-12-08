<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\ConflitoException;
use App\Exception\HttpException;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Service\ConsultaService;
use App\Service\MedicoService;
use App\Service\PacienteService;
use PDOException;
use Throwable;

/**
 * Traduz exceções em respostas HTTP.
 * É o único lugar que conhece o formato JSON de erro: as exceções de negócio
 * (NotFoundException, ValidationException) carregam apenas dados semânticos e
 * não sabem qual status HTTP lhes corresponde. Também é aqui que a recusa do
 * banco (SQLSTATE 23000) vira 409 — e só vira cpf_conflict quando a restrição
 * violada é realmente a do CPF.
 */
final class ErrorHandler
{
    public function toResponse(Throwable $exception): Response
    {
        if ($exception instanceof ValidationException) {
            return $this->validationResponse($exception);
        }

        if ($exception instanceof NotFoundException) {
            return $this->notFoundResponse($exception);
        }

        if ($exception instanceof ConflitoException) {
            return $this->conflitoResponse($exception);
        }

        if ($exception instanceof PDOException && $this->isIntegrityViolation($exception)) {
            return $this->integrityResponse($exception);
        }

        if (!$exception instanceof HttpException) {
            error_log(sprintf('[api] %s: %s', $exception::class, $exception->getMessage()));

            return Response::json([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'Erro interno do servidor.',
                ],
            ], 500);
        }

        return Response::json(
            ['error' => $this->payload($exception)],
            $exception->status(),
            $this->headersFor($exception),
        );
    }

    private function validationResponse(ValidationException $exception): Response
    {
        return Response::json([
            'error' => [
                'code' => 'validation_error',
                'message' => $exception->getMessage(),
                'fields' => $exception->fields(),
            ],
        ], 422);
    }

    private function conflitoResponse(ConflitoException $exception): Response
    {
        $erro = ['code' => $exception->codigo(), 'message' => $exception->getMessage()];

        if ($exception->detalhes() !== []) {
            $erro['details'] = $exception->detalhes();
        }

        return Response::json(['error' => $erro], 409);
    }

    private function notFoundResponse(NotFoundException $exception): Response
    {
        return Response::json([
            'error' => [
                'code' => 'not_found',
                'message' => $exception->getMessage(),
            ],
        ], 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(HttpException $exception): array
    {
        return [
            'code' => $exception->errorCode(),
            'message' => $exception->getMessage(),
        ];
    }

    /**
     * SQLSTATE 23000 cobre qualquer violação de integridade (UNIQUE, NOT NULL,
     * FOREIGN KEY, CHECK). Só a UNIQUE de cpf tem tradução específica; as
     * demais recebem uma mensagem genérica, em vez de culpar o CPF.
     */
    private function isIntegrityViolation(PDOException $exception): bool
    {
        return (string) $exception->getCode() === '23000';
    }

    private function integrityResponse(PDOException $exception): Response
    {
        if ($this->isCpfUniqueViolation($exception)) {
            return $this->cpfConflictResponse();
        }

        // SQLite cita as colunas (medicos.crm_numero), o MySQL cita a chave (uk_medicos_crm).
        $mensagem = $exception->getMessage();

        if (str_contains($mensagem, 'uk_medicos_crm') || str_contains($mensagem, 'medicos.crm_numero')) {
            return Response::json([
                'error' => [
                    'code' => 'crm_conflict',
                    'message' => MedicoService::MENSAGEM_CRM_DUPLICADO,
                    'fields' => ['crm_numero' => MedicoService::MENSAGEM_CRM_DUPLICADO],
                ],
            ], 409);
        }

        // As chaves de consulta têm horario_ativo no nome: o SQLite cita a coluna, o MySQL a chave.
        if (str_contains($mensagem, 'horario_ativo')) {
            return Response::json([
                'error' => [
                    'code' => 'horario_conflito',
                    'message' => ConsultaService::MENSAGEM_HORARIO_CONFLITO,
                    'fields' => ['data_hora' => ConsultaService::MENSAGEM_HORARIO_CONFLITO],
                ],
            ], 409);
        }

        error_log(sprintf('[api] integridade: %s', $exception->getMessage()));

        return Response::json([
            'error' => [
                'code' => 'integrity_conflict',
                'message' => 'A operação viola uma restrição de integridade do banco de dados.',
            ],
        ], 409);
    }

    /**
     * A restrição UNIQUE falando: o CPF chegou duas vezes ao banco.
     * O serviço já barra o caso comum com 422; este ramo cobre a corrida
     * entre a consulta de CPF e o INSERT.
     */
    private function isCpfUniqueViolation(PDOException $exception): bool
    {
        $mensagem = strtolower($exception->getMessage());

        return str_contains($mensagem, 'cpf')
            && (str_contains($mensagem, 'unique') || str_contains($mensagem, 'duplicate'));
    }

    private function cpfConflictResponse(): Response
    {
        return Response::json([
            'error' => [
                'code' => 'cpf_conflict',
                'message' => PacienteService::MENSAGEM_CPF_DUPLICADO,
                'fields' => ['cpf' => PacienteService::MENSAGEM_CPF_DUPLICADO],
            ],
        ], 409);
    }

    /**
     * @return array<string, string>
     */
    private function headersFor(HttpException $exception): array
    {
        if ($exception instanceof MethodNotAllowedException) {
            return ['Allow' => implode(', ', $exception->allowedMethods())];
        }

        return [];
    }
}
