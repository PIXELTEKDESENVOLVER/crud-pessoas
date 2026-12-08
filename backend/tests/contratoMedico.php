<?php

declare(strict_types=1);

use App\Domain\Medico;
use App\Repository\MedicoRepository;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

/**
 * O contrato de MedicoRepository: roda no SQLite em memória (unidade.php) e no
 * MySQL (unidadeMysql.php). Não há dublê em memória do médico — as regras do
 * serviço são testadas com o próprio SQLite em memória.
 */
function medicoDeTeste(string $nome, string $numero, string $uf, string $especialidade = 'Cardiologia', bool $ativo = true): Medico
{
    return new Medico(null, $nome, $numero, $uf, $especialidade, $ativo);
}

function contratoMedico(MedicoRepository $repositorio, string $onde, RelogioFixo $relogio): int
{
    $casos = 0;

    afirmarIgual([], $repositorio->todos(), "[$onde] a coleção começa vazia");
    $casos++;

    $bruno = $repositorio->criar(medicoDeTeste('Bruno Lima', '123456', 'SP'));
    afirmar("[$onde] criar devolve o id gravado", $bruno->id() !== null);
    afirmarIgual(
        ['Bruno Lima', '123456', 'SP', 'Cardiologia', true],
        [$bruno->nome(), $bruno->crmNumero(), $bruno->crmUf(), $bruno->especialidade(), $bruno->ativo()],
        "[$onde] criar devolve os campos inteiros",
    );
    afirmarIgual(RelogioDoSistema::carimboUtc($relogio->agora()), $bruno->criadoEm(), "[$onde] criado_em vem do relógio");
    $casos += 3;

    $alvaro = $repositorio->criar(medicoDeTeste('Álvaro Souza', '0123', 'RJ', 'Pediatria', false));
    afirmar("[$onde] ativo volta como bool false, não \"0\"", $repositorio->buscar((int) $alvaro->id())?->ativo() === false);
    afirmarIgual('0123', $repositorio->buscar((int) $alvaro->id())?->crmNumero(), "[$onde] zero à esquerda fica");
    $casos += 2;

    afirmarIgual(
        ['Álvaro Souza', 'Bruno Lima'],
        array_map(static fn (Medico $m): string => $m->nome(), $repositorio->todos()),
        "[$onde] ordena pelo nome sem acento",
    );
    afirmarIgual(
        ['Bruno Lima'],
        array_map(static fn (Medico $m): string => $m->nome(), $repositorio->todos(true)),
        "[$onde] todos(true) omite os inativos",
    );
    $casos += 2;

    afirmarIgual($bruno->id(), $repositorio->buscarPorCrm('123456', 'SP')?->id(), "[$onde] buscarPorCrm acha com a UF certa");
    afirmarIgual(null, $repositorio->buscarPorCrm('123456', 'MG'), "[$onde] buscarPorCrm com outra UF não acha");
    $casos += 2;

    $outraUf = $repositorio->criar(medicoDeTeste('Carla Dias', '123456', 'MG'));
    afirmar("[$onde] o mesmo número em outra UF grava", $outraUf->id() !== null);
    $casos++;

    $erro = capturar(static fn () => $repositorio->criar(medicoDeTeste('Daniel Reis', '123456', 'SP')));
    afirmar(
        "[$onde] mesmo número e UF é recusado pelo UNIQUE uk_medicos_crm",
        // SQLite cita as colunas (medicos.crm_numero), o MySQL cita a chave (uk_medicos_crm).
        $erro instanceof PDOException && (string) $erro->getCode() === '23000'
            && (str_contains($erro->getMessage(), 'uk_medicos_crm') || str_contains($erro->getMessage(), 'medicos.crm_numero')),
        'recebi ' . ($erro instanceof Throwable ? $erro->getMessage() : get_debug_type($erro)),
    );
    $casos++;

    $editado = new Medico($bruno->id(), 'Bruno Lima Neto', '654321', 'SP', 'Neurologia', false, $bruno->criadoEm());
    afirmar("[$onde] atualizar existente devolve true", $repositorio->atualizar($editado));
    $relido = $repositorio->buscar((int) $bruno->id());
    afirmarIgual(
        ['Bruno Lima Neto', '654321', 'Neurologia', false, $bruno->criadoEm()],
        [$relido?->nome(), $relido?->crmNumero(), $relido?->especialidade(), $relido?->ativo(), $relido?->criadoEm()],
        "[$onde] atualizar grava os campos e mantém criado_em",
    );
    $casos += 2;

    afirmar("[$onde] atualizar inexistente devolve false", !$repositorio->atualizar($editado->comId(9999)));
    afirmar("[$onde] remover existente devolve true", $repositorio->remover((int) $outraUf->id()));
    afirmar("[$onde] remover inexistente devolve false", !$repositorio->remover(9999));
    afirmarIgual(null, $repositorio->buscar((int) $outraUf->id()), "[$onde] removido não é mais encontrado");
    $casos += 4;

    return $casos;
}
