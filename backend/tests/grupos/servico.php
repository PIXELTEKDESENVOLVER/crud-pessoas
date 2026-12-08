<?php

declare(strict_types=1);

use App\Domain\PacienteValidator;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\ConsultasDoPaciente;
use App\Repository\PacienteRepository;
use App\Service\PacienteService;

/** Dublê das consultas do paciente: devolve o número que o teste mandar e conta as perguntas. */
final class ConsultasDoPacienteFalsas implements ConsultasDoPaciente
{
    public int $quantas = 0;
    public int $perguntas = 0;

    public function contarDoPaciente(int $pacienteId): int
    {
        $this->perguntas++;

        return $this->quantas;
    }
}

/**
 * O serviço testado com o dublê de repositório: regra de negócio sem banco.
 * @return array{0: PacienteRepository, 1: PacienteService, 2: ConsultasDoPacienteFalsas}
 */
function servicoDeTeste(): array
{
    $repositorio = new PacienteRepositoryEmMemoria(relogioDeTeste());
    $consultas = new ConsultasDoPacienteFalsas();

    return [$repositorio, new PacienteService($repositorio, new PacienteValidator(relogioDeTeste()), $consultas), $consultas];
}

function testeRemoverPacienteComConsultas(): int
{
    $casos = 0;
    [, $servico, $consultas] = servicoDeTeste();
    $maria = $servico->criar(dadosValidos());

    $consultas->quantas = 2;
    $conflito = capturar(static fn () => $servico->remover((int) $maria->id()));
    afirmarIgual(
        ['paciente_com_consultas', 'Este paciente tem consultas registradas e não pode ser excluído.'],
        $conflito instanceof ConflitoException ? [$conflito->codigo(), $conflito->getMessage()] : get_debug_type($conflito),
        'excluir paciente com consultas dá 409 paciente_com_consultas',
    );
    afirmarIgual(1, count($servico->listar()), 'e o paciente continua lá');
    $casos += 2;

    $consultas->perguntas = 0;
    afirmar('excluir inexistente dá 404', capturar(static fn () => $servico->remover(999)) instanceof NotFoundException);
    afirmarIgual(0, $consultas->perguntas, 'o 404 vem antes de perguntar pelas consultas');
    $casos += 2;

    $consultas->quantas = 0;
    $servico->remover((int) $maria->id());
    afirmarIgual([], $servico->listar(), 'sem consultas, exclui');
    $casos++;

    return $casos;
}

function testeServico(): int
{
    $casos = 0;
    [$repositorio, $servico] = servicoDeTeste();

    afirmarIgual([], $servico->listar(), 'lista vazia quando não há ninguém');
    $casos++;

    $maria = $servico->criar(dadosValidos());
    afirmarIgual(
        [1, 'Maria da Silva', '11144477735'],
        [$maria->id(), $maria->nome(), $maria->cpf()->digitos()],
        'criar grava e devolve o paciente com id e CPF normalizados',
    );
    $casos++;
    afirmarIgual(1, count($servico->listar()), 'e o paciente passa a aparecer na lista');
    $casos++;

    $duplicada = capturar(static fn () => $servico->criar(dadosValidos(['nome' => 'Outro Paciente'])));
    afirmar('CPF repetido vira ValidationException', $duplicada instanceof ValidationException);
    $casos++;
    afirmarIgual(
        ['cpf' => 'Já existe um paciente cadastrado com este CPF.'],
        $duplicada instanceof ValidationException ? $duplicada->fields() : [],
        'com a mensagem no campo cpf',
    );
    $casos++;
    afirmarIgual(1, count($servico->listar()), 'e nada é gravado na tentativa repetida');
    $casos++;

    // O CPF repetido é um erro do campo cpf; os outros campos errados não
    // escondem esse erro nem são escondidos por ele.
    $doisProblemas = capturar(static fn () => $servico->criar(
        dadosValidos(['nome' => '', 'rg' => '1']),
    ));
    afirmar(
        'CPF repetido e campos inválidos chegam juntos',
        $doisProblemas instanceof ValidationException
            && isset(
                $doisProblemas->fields()['nome'],
                $doisProblemas->fields()['rg'],
                $doisProblemas->fields()['cpf'],
            ),
    );
    $casos++;
    afirmarIgual(
        ['nome', 'rg', 'cpf'],
        $doisProblemas instanceof ValidationException ? array_keys($doisProblemas->fields()) : [],
        'e os três erros apontam os três campos',
    );
    $casos++;

    $invalida = capturar(static fn () => $servico->criar(
        ['nome' => '', 'cpf' => '', 'rg' => '', 'nome_genitora' => ''],
    ));
    afirmar('dados inválidos viram ValidationException', $invalida instanceof ValidationException);
    $casos++;
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'nome_genitora', 'data_nascimento', 'telefone'],
        $invalida instanceof ValidationException ? array_keys($invalida->fields()) : [],
        'com um erro por campo',
    );
    $casos++;

    afirmarIgual('Maria da Silva', $servico->buscar(1)->nome(), 'buscar devolve o paciente pelo id');
    $casos++;
    $ausente = capturar(static fn () => $servico->buscar(99));
    afirmar('buscar id ausente vira NotFoundException', $ausente instanceof NotFoundException);
    $casos++;

    $antesDaValidacao = capturar(static fn () => $servico->atualizar(99, ['nome' => '']));
    afirmar(
        'atualizar id ausente responde 404 antes de reclamar dos campos',
        $antesDaValidacao instanceof NotFoundException,
    );
    $casos++;

    $alterada = $servico->atualizar(1, dadosValidos(['nome' => 'Maria Santos']));
    afirmarIgual('Maria Santos', $alterada->nome(), 'atualizar devolve o paciente com o nome novo');
    $casos++;
    afirmarIgual(
        'Maria Santos',
        $repositorio->buscar(1)?->nome() ?? '',
        'e o mesmo CPF com nome novo é gravado no repositório',
    );
    $casos++;

    $ana = $servico->criar(dadosValidos(['nome' => 'Ana Clara', 'cpf' => '529.982.247-25']));
    $roubo = capturar(static fn () => $servico->atualizar(
        (int) $ana->id(),
        dadosValidos(['nome' => 'Ana Clara', 'cpf' => '111.444.777-35']),
    ));
    afirmar(
        'atualizar com o CPF de outro paciente é recusado no campo cpf',
        $roubo instanceof ValidationException && isset($roubo->fields()['cpf']),
    );
    $casos++;
    afirmarIgual(
        '52998224725',
        $repositorio->buscar((int) $ana->id())?->cpf()->digitos() ?? '',
        'e o CPF do paciente continua o original',
    );
    $casos++;

    $removerAusente = capturar(static fn () => $servico->remover(99));
    afirmar('remover id ausente vira NotFoundException', $removerAusente instanceof NotFoundException);
    $casos++;
    $servico->remover(1);
    afirmarIgual(1, count($servico->listar()), 'remover tira o paciente da coleção');
    $casos++;

    return $casos;
}
