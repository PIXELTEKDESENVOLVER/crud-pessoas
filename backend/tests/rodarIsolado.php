<?php

declare(strict_types=1);

/**
 * Suíte HTTP isolada: sobe uma API própria e roda tests/rodar.php contra ela.
 *
 *   php backend/tests/rodarIsolado.php
 *   docker compose --profile testes run --rm testes
 *
 * A API de teste usa o servidor embutido do PHP e um SQLite temporário, com
 * o relógio fixo (APP_ENV=teste). Nada encosta no banco de demonstração, e
 * tudo é apagado no fim, passe ou falhe.
 */

use App\Database\ConfiguracaoBanco;
use App\Database\Connection;
use App\Database\Esquema;
use App\Domain\Usuario;
use App\Repository\PdoAutenticacaoRepository;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;

require dirname(__DIR__) . '/src/autoload.php';

const RELOGIO_DA_SUITE = '2026-12-07 10:00:00';
const ORIGEM_DA_SUITE = 'http://localhost:8080';
// Usuário só do banco temporário: a suíte entra com ele antes dos casos (5.5).
const EMAIL_DA_SUITE = 'suite@clinica.local';
const SENHA_DA_SUITE = 'senha-da-suite-123';

function portaLivre(int $inicial): int
{
    for ($porta = $inicial; $porta < $inicial + 50; $porta++) {
        $conexao = @fsockopen('127.0.0.1', $porta, $codigo, $mensagem, 0.2);

        if ($conexao === false) {
            return $porta;
        }

        fclose($conexao);
    }

    throw new RuntimeException("nenhuma porta livre entre $inicial e " . ($inicial + 49));
}

/** @param array<string, string> $extras */
function ambienteCom(array $extras): array
{
    return $extras + getenv();
}

function esperarSaude(string $url, float $limiteSegundos): bool
{
    $fim = microtime(true) + $limiteSegundos;

    while (microtime(true) < $fim) {
        if (@file_get_contents($url . '/health') !== false) {
            return true;
        }

        usleep(100_000);
    }

    return false;
}

$raiz = dirname(__DIR__);
$banco = tempnam(sys_get_temp_dir(), 'clinica-teste-');
$log = $banco . '.log';
$servidor = null;
$codigoDeSaida = 1;

try {
    $pdo = Connection::create(ConfiguracaoBanco::sqlite($banco));
    Esquema::aplicar($pdo, 'sqlite');
    $relogio = new RelogioFixo(new DateTimeImmutable(RELOGIO_DA_SUITE, new DateTimeZone(RelogioDoSistema::FUSO)));
    (new PdoAutenticacaoRepository($pdo, $relogio))
        ->criarUsuario(new Usuario(null, 'Suíte HTTP', EMAIL_DA_SUITE, password_hash(SENHA_DA_SUITE, PASSWORD_DEFAULT)));
    $pdo = null;

    $porta = portaLivre(8099);
    $url = "http://127.0.0.1:$porta";

    $servidor = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$porta", '-t', "$raiz/public", "$raiz/public/index.php"],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $tubos,
        $raiz,
        ambienteCom([
            'DB_DRIVER' => 'sqlite',
            'DB_PATH' => $banco,
            'APP_ENV' => 'teste',
            'RELOGIO_FIXO' => RELOGIO_DA_SUITE,
            'CORS_ALLOWED_ORIGINS' => ORIGEM_DA_SUITE,
            'SEED' => '0',
        ]),
    );

    if (!is_resource($servidor) || !esperarSaude($url, 10.0)) {
        throw new RuntimeException("a API de teste não respondeu em $url/health (log: $log)");
    }

    echo "[isolado] API de teste em $url, banco temporário $banco\n\n";

    $suite = proc_open(
        [PHP_BINARY, __DIR__ . '/rodar.php'],
        [0 => STDIN, 1 => STDOUT, 2 => STDERR],
        $tubosDaSuite,
        $raiz,
        ambienteCom(['APP_URL' => $url, 'ORIGEM_PERMITIDA' => ORIGEM_DA_SUITE, 'APP_EMAIL' => EMAIL_DA_SUITE, 'APP_SENHA' => SENHA_DA_SUITE]),
    );

    $codigoDeSaida = is_resource($suite) ? proc_close($suite) : 1;
} catch (Throwable $erro) {
    fwrite(STDERR, '[isolado] ' . $erro->getMessage() . PHP_EOL);
    $codigoDeSaida = 1;
} finally {
    if (is_resource($servidor)) {
        proc_terminate($servidor);
        proc_close($servidor);
    }

    foreach ([$banco, "$banco-journal", "$banco-wal", "$banco-shm", $log] as $arquivo) {
        if (is_file($arquivo)) {
            @unlink($arquivo);
        }
    }
}

exit($codigoDeSaida);
