<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\Connection;
use App\Database\Semeador;
use App\Repository\PdoMedicoRepository;
use App\Repository\PdoPacienteRepository;

require dirname(__DIR__) . '/src/autoload.php';

/**
 * Grava os dados de demonstração se o banco estiver vazio.
 * Roda depois do init-db.php (no container e no iniciar.ps1). SEED=0 desliga.
 */

if (getenv('SEED') === '0') {
    fwrite(STDOUT, '[seed] desligado (SEED=0)' . PHP_EOL);
    exit(0);
}

try {
    $pdo = Connection::create(Config::banco());
    $criadas = (new Semeador(
        new PdoPacienteRepository($pdo, Config::relogio()),
        new PdoMedicoRepository($pdo, Config::relogio()),
    ))->semear();
} catch (Throwable $erro) {
    fwrite(STDERR, '[seed] ' . $erro->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "[seed] {$criadas['pacientes']} paciente(s) e {$criadas['medicos']} médico(s) criado(s)" . PHP_EOL);
