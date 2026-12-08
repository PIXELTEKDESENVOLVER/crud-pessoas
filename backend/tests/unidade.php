<?php

declare(strict_types=1);

/**
 * Suíte de unidade: nada de rede, nada de Apache, nada de banco em arquivo.
 *
 *   php backend/tests/unidade.php
 *   docker compose --profile testes run --rm unidade
 *
 * Cada grupo devolve quantos casos rodou; o contrato roda duas vezes, uma
 * contra o SQLite em memória e outra contra o dublê.
 */

require __DIR__ . '/assertivas.php';
require_once dirname(__DIR__) . '/src/autoload.php';
require_once __DIR__ . '/repositorioEmMemoria.php';
require_once __DIR__ . '/apoioPaciente.php';
require_once __DIR__ . '/contrato.php';
require_once __DIR__ . '/contratoMedico.php';
require_once __DIR__ . '/consultaEmMemoria.php';
require_once __DIR__ . '/contratoConsulta.php';
require_once __DIR__ . '/contratoPainel.php';
require_once __DIR__ . '/contratoAutenticacao.php';

foreach (glob(__DIR__ . '/grupos/*.php') ?: [] as $arquivo) {
    require_once $arquivo;
}

/** SQLite em memória com o mesmo esquema do container: contrato sem arquivo. */
function bancoEmMemoria(): PDO
{
    $pdo = App\Database\Connection::create(App\Database\ConfiguracaoBanco::sqlite(':memory:'));
    App\Database\Esquema::aplicar($pdo, 'sqlite');

    return $pdo;
}

/** O mesmo instante em todos os testes de unidade: 07/12/2026, 10h em São Paulo. */
function relogioDeTeste(): App\Tempo\RelogioFixo
{
    return new App\Tempo\RelogioFixo(
        new DateTimeImmutable('2026-12-07 10:00:00', new DateTimeZone(App\Tempo\RelogioDoSistema::FUSO)),
    );
}

$testes = [
    'relógio' => 'testeRelogio',
    'nome de busca' => 'testeNomeBusca',
    'configuração' => 'testeConfiguracao',
    'esquema' => 'testeEsquema',
    'semeador' => 'testeSemeador',
    'semeador de consultas' => 'testeSemeadorDeConsultas',
    'semeador de usuários' => 'testeSemeadorDeUsuarios',
    'cpf' => 'testeCpf',
    'validação' => 'testeValidacao',
    'validação de médico' => 'testeValidacaoMedico',
    'horário' => 'testeHorario',
    'status da consulta' => 'testeStatusConsulta',
    'validação de consulta' => 'testeValidacaoConsulta',
    'filtro de consultas' => 'testeFiltroConsultas',
    'resultado' => 'testeResultado',
    'rotas' => 'testeRotas',
    'serviço' => 'testeServico',
    'erros' => 'testeErros',
    'serviço de médico' => 'testeServicoMedico',
    'médico com consultas reais' => 'testeMedicoComConsultasReais',
    'paciente com consultas' => 'testeRemoverPacienteComConsultas',
    'serviço de consulta' => 'testeServicoConsulta',
    'erros de médico' => 'testeErrosDeMedico',
    'erros de consulta' => 'testeErrosDeConsulta',
    'painel' => 'testePainel',
    'autenticação' => 'testeAutenticacao',
    'token no cabeçalho' => 'testeBearer',
    'contrato: SQLite' => static fn (): int
        => contrato(new App\Repository\PdoPacienteRepository(bancoEmMemoria(), relogioDeTeste()), 'sqlite', relogioDeTeste()),
    'contrato: memória' => static fn (): int
        => contrato(new PacienteRepositoryEmMemoria(relogioDeTeste()), 'memória', relogioDeTeste()),
    'contrato de médico: SQLite' => static fn (): int
        => contratoMedico(new App\Repository\PdoMedicoRepository(bancoEmMemoria(), relogioDeTeste()), 'sqlite', relogioDeTeste()),
    'contrato de consulta: SQLite' => static function (): int {
        $pdo = bancoEmMemoria();

        return contratoConsulta(
            new App\Repository\PdoConsultaRepository($pdo, relogioDeTeste()),
            new App\Repository\PdoPacienteRepository($pdo, relogioDeTeste()),
            new App\Repository\PdoMedicoRepository($pdo, relogioDeTeste()),
            'sqlite',
            relogioDeTeste(),
        );
    },
    'contrato de consulta: memória' => static function (): int {
        $pacientes = new PacienteRepositoryEmMemoria(relogioDeTeste());
        $medicos = new App\Repository\PdoMedicoRepository(bancoEmMemoria(), relogioDeTeste());

        return contratoConsulta(
            new ConsultaRepositoryEmMemoria(relogioDeTeste(), $pacientes, $medicos),
            $pacientes,
            $medicos,
            'memória',
            relogioDeTeste(),
        );
    },
    'contrato de autenticação: SQLite' => static fn (): int
        => contratoAutenticacao(new App\Repository\PdoAutenticacaoRepository(bancoEmMemoria(), relogioDeTeste()), 'sqlite'),
    'contrato do painel: SQLite' => static function (): int {
        $pdo = bancoEmMemoria();

        return contratoPainel(
            new App\Repository\PdoPainelRepository($pdo),
            new App\Repository\PdoConsultaRepository($pdo, relogioDeTeste()),
            new App\Repository\PdoPacienteRepository($pdo, relogioDeTeste()),
            new App\Repository\PdoMedicoRepository($pdo, relogioDeTeste()),
            'sqlite',
        );
    },
];

$inicio = hrtime(true);
$falhas = 0;
$casos = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $quantos = $funcao();
        $casos += $quantos;
        echo "ok    $nome ($quantos casos)\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

$duracao = (hrtime(true) - $inicio) / 1e6;

echo "\n" . count($testes) . " grupos, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
