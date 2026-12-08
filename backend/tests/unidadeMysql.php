<?php

declare(strict_types=1);

/**
 * O contrato de PacienteRepository contra o MySQL de verdade.
 *
 *   docker compose --profile testes run --rm unidade-mysql
 *
 * Usa um banco separado (clinica_teste), recriado a cada execução, para nunca
 * encostar nos dados de demonstração do banco "clinica".
 */

use App\Database\ConfiguracaoBanco;
use App\Database\Connection;
use App\Database\Esquema;
use App\Repository\PdoMedicoRepository;
use App\Repository\PdoPacienteRepository;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

require __DIR__ . '/assertivas.php';
require_once dirname(__DIR__) . '/src/autoload.php';
require_once __DIR__ . '/apoioPaciente.php';
require_once __DIR__ . '/contrato.php';
require_once __DIR__ . '/contratoMedico.php';

const BANCO_DE_TESTE = 'clinica_teste';

$host = getenv('DB_HOST') ?: 'db';
$porta = (int) (getenv('DB_PORT') ?: 3306);
$usuario = getenv('DB_USER') ?: 'root';
$senha = getenv('DB_PASSWORD') ?: 'root';

$inicio = hrtime(true);
$falhas = 0;
$casos = 0;

try {
    $servidor = new PDO("mysql:host=$host;port=$porta;charset=utf8mb4", $usuario, $senha, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $servidor->exec('CREATE DATABASE IF NOT EXISTS ' . BANCO_DE_TESTE . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');

    $pdo = Connection::create(ConfiguracaoBanco::mysql($host, $porta, BANCO_DE_TESTE, $usuario, $senha));
    $pdo->exec('DROP TABLE IF EXISTS medicos');
    $pdo->exec('DROP TABLE IF EXISTS pacientes');
    Esquema::aplicar($pdo, 'mysql');

    $relogio = new RelogioFixo(new DateTimeImmutable('2026-12-07 10:00:00', new DateTimeZone(RelogioDoSistema::FUSO)));
    $casos = contrato(new PdoPacienteRepository($pdo, $relogio), 'mysql', $relogio);
    echo "ok    contrato: mysql ($casos casos)\n";

    $deMedico = contratoMedico(new PdoMedicoRepository($pdo, $relogio), 'mysql', $relogio);
    $casos += $deMedico;
    echo "ok    contrato de médico: mysql ($deMedico casos)\n";
} catch (Throwable $erro) {
    $falhas++;
    echo "FALHA contrato: mysql\n      " . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
}

$duracao = (hrtime(true) - $inicio) / 1e6;

echo "\n2 grupos, $casos casos, $falhas falha(s) em " . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
