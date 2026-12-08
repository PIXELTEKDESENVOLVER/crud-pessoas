<?php

declare(strict_types=1);

use App\Domain\MedicoValidator;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\ErrorHandler;
use App\Repository\ConsultasDoMedico;
use App\Repository\PdoMedicoRepository;
use App\Repository\SemConsultas;
use App\Service\MedicoService;

/**
 * Dublê das consultas: devolve os números que o teste mandar e conta as
 * perguntas — as consultas de verdade só chegam na Etapa 4.
 */
final class ConsultasFalsas implements ConsultasDoMedico
{
    public int $todas = 0;
    public int $pendentes = 0;
    public int $perguntasPendentes = 0;

    public function contarTodas(int $medicoId): int
    {
        return $this->todas;
    }

    public function contarPendentes(int $medicoId): int
    {
        $this->perguntasPendentes++;

        return $this->pendentes;
    }
}

/**
 * @return array{0: MedicoService, 1: ConsultasFalsas}
 */
function servicoMedicoDeTeste(): array
{
    $consultas = new ConsultasFalsas();
    $servico = new MedicoService(new PdoMedicoRepository(bancoEmMemoria(), relogioDeTeste()), new MedicoValidator(), $consultas);

    return [$servico, $consultas];
}

function testeServicoMedico(): int
{
    $casos = 0;
    [$servico, $consultas] = servicoMedicoDeTeste();

    $carlos = $servico->criar(dadosMedicoValidos());
    afirmarIgual(true, $carlos->ativo(), 'criar sem ativo grava ativo');
    $casos++;

    $duplicado = capturar(static fn () => $servico->criar(dadosMedicoValidos(['nome' => 'Outro Médico'])));
    afirmarIgual(
        ['crm_numero' => 'Já existe um médico com este CRM nesta UF.'],
        $duplicado instanceof ValidationException ? $duplicado->fields() : get_debug_type($duplicado),
        'CRM repetido na mesma UF dá 422 no campo crm_numero',
    );
    $casos++;

    $outraUf = $servico->criar(dadosMedicoValidos(['nome' => 'Diana Rocha', 'crm_uf' => 'RJ']));
    afirmar('o mesmo número em outra UF passa', $outraUf->id() !== null);
    $casos++;

    $proprio = $servico->atualizar((int) $carlos->id(), dadosMedicoValidos(['nome' => 'Carlos Pereira Filho']));
    afirmarIgual('Carlos Pereira Filho', $proprio->nome(), 'atualizar o próprio sem trocar o CRM passa');
    $casos++;

    $roubo = capturar(static fn () => $servico->atualizar((int) $outraUf->id(), dadosMedicoValidos(['nome' => 'Diana Rocha'])));
    afirmarIgual(
        ['crm_numero' => 'Já existe um médico com este CRM nesta UF.'],
        $roubo instanceof ValidationException ? $roubo->fields() : get_debug_type($roubo),
        'atualizar outro para um CRM existente dá 422',
    );
    $casos++;

    $ausente = capturar(static fn () => $servico->atualizar(999, []));
    afirmar('404 antes de validar', $ausente instanceof NotFoundException);
    $casos++;

    $servico->atualizar((int) $carlos->id(), dadosMedicoValidos(['ativo' => false]));
    $semAtivo = $servico->atualizar((int) $carlos->id(), dadosMedicoValidos());
    afirmarIgual(false, $semAtivo->ativo(), 'ativo ausente no PUT mantém o valor atual');
    $casos++;

    $consultas->perguntasPendentes = 0;
    $consultas->pendentes = 5;
    $servico->atualizar((int) $carlos->id(), dadosMedicoValidos(['ativo' => false]));
    $servico->atualizar((int) $carlos->id(), dadosMedicoValidos(['ativo' => true]));
    afirmarIgual(0, $consultas->perguntasPendentes, 'desativar quem já está inativo e reativar não consultam pendentes');
    $casos++;

    $consultas->pendentes = 3;
    $pendentes = capturar(static fn () => $servico->atualizar((int) $carlos->id(), dadosMedicoValidos(['ativo' => false])));
    afirmarIgual(
        [
            'medico_com_consultas_pendentes',
            'Este médico tem 3 consulta(s) futura(s) agendada(s) ou confirmada(s). Cancele-as antes de desativar.',
            ['pendentes' => 3],
        ],
        $pendentes instanceof ConflitoException
            ? [$pendentes->codigo(), $pendentes->getMessage(), $pendentes->detalhes()]
            : get_debug_type($pendentes),
        'desativar com consultas pendentes dá conflito com a quantidade',
    );
    afirmarIgual(true, $servico->buscar((int) $carlos->id())->ativo(), 'e o médico continua ativo');
    $casos += 2;

    $consultas->pendentes = 0;
    afirmarIgual(false, $servico->atualizar((int) $carlos->id(), dadosMedicoValidos(['ativo' => false]))->ativo(), 'sem pendentes, desativa');
    $casos++;

    afirmarIgual(['Diana Rocha'], array_map(static fn ($m) => $m->nome(), $servico->listar(true)), 'listar(true) só traz ativos');
    $casos++;

    $consultas->todas = 2;
    $comConsultas = capturar(static fn () => $servico->remover((int) $outraUf->id()));
    afirmarIgual(
        ['medico_com_consultas', 'Este médico tem consultas registradas e não pode ser excluído. Desative o cadastro.'],
        $comConsultas instanceof ConflitoException ? [$comConsultas->codigo(), $comConsultas->getMessage()] : get_debug_type($comConsultas),
        'excluir médico com consultas dá conflito',
    );
    afirmar('e o médico continua lá', $servico->buscar((int) $outraUf->id())->id() !== null);
    $casos += 2;

    $consultas->todas = 0;
    $servico->remover((int) $outraUf->id());
    afirmar('sem consultas, exclui', capturar(static fn () => $servico->buscar((int) $outraUf->id())) instanceof NotFoundException);
    afirmar('excluir inexistente dá 404', capturar(static fn () => $servico->remover(999)) instanceof NotFoundException);
    $casos += 2;

    afirmarIgual(0, (new SemConsultas())->contarTodas(1) + (new SemConsultas())->contarPendentes(1), 'SemConsultas responde 0 até a Etapa 4');
    $casos++;

    return $casos;
}

function testeErrosDeMedico(): int
{
    $casos = 0;
    $handler = new ErrorHandler();

    $resposta = $handler->toResponse(new ConflitoException('medico_com_consultas_pendentes', 'Texto.', ['pendentes' => 2]));
    afirmarIgual(
        [409, ['code' => 'medico_com_consultas_pendentes', 'message' => 'Texto.', 'details' => ['pendentes' => 2]]],
        [$resposta->status, $resposta->body['error'] ?? null],
        'ConflitoException vira 409 com code, message e details',
    );
    $casos++;

    $semDetalhes = $handler->toResponse(new ConflitoException('medico_com_consultas', 'Texto.'));
    afirmar('sem detalhes, a chave details não aparece', !array_key_exists('details', $semDetalhes->body['error'] ?? []));
    $casos++;

    foreach ([
        'sqlite' => 'UNIQUE constraint failed: medicos.crm_numero, medicos.crm_uf',
        'mysql' => "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '123456-SP' for key 'medicos.uk_medicos_crm'",
    ] as $banco => $mensagem) {
        $crm = $handler->toResponse(new PDOException($mensagem, 23000));
        afirmarIgual(
            [409, 'crm_conflict', ['crm_numero' => 'Já existe um médico com este CRM nesta UF.']],
            [$crm->status, $crm->body['error']['code'] ?? '', $crm->body['error']['fields'] ?? []],
            "UNIQUE do CRM ($banco) vira crm_conflict",
        );
        $casos++;
    }

    return $casos;
}
