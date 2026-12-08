<?php

declare(strict_types=1);

/**
 * Suíte HTTP: o contrato visto de fora, como o frontend vê.
 *
 *   php backend/tests/rodarIsolado.php         (recomendado)
 *   APP_URL=http://localhost:8081 php backend/tests/rodar.php
 *
 * Caminho normal: php backend/tests/rodarIsolado.php, que sobe uma API com
 * banco temporário e roda esta suíte contra ela. Rodar este arquivo direto
 * (APP_URL) usa o banco da API apontada; evite o banco de demonstração.
 * Os casos ficam em casos/crud.php e casos/protocolo.php; o apoio (pedido,
 * CPF novo, paciente descartável) em apoioHttp.php.
 */

require __DIR__ . '/assertivas.php';
require __DIR__ . '/http.php';
require __DIR__ . '/apoioHttp.php';
require __DIR__ . '/casos/crud.php';
require __DIR__ . '/casos/protocolo.php';
require __DIR__ . '/casos/medicos.php';
require __DIR__ . '/casos/consultas.php';
require __DIR__ . '/casos/painel.php';
require __DIR__ . '/casos/login.php';

define('URL', rtrim(getenv('APP_URL') ?: 'http://localhost:8081', '/'));
define('ORIGEM', getenv('ORIGEM_PERMITIDA') ?: 'http://localhost:8080');
// O usuário que o rodarIsolado.php cria no banco temporário (ou o da recepção, contra a API de demonstração).
define('EMAIL_DA_SUITE', getenv('APP_EMAIL') ?: 'recepcao@clinica.local');
define('SENHA_DA_SUITE', getenv('APP_SENHA') ?: 'recepcao123');

// 5.5: os testes HTTP fazem login antes. Sem login não há suíte.
$login = requisitar(URL . '/login', 'POST', json_encode(['email' => EMAIL_DA_SUITE, 'senha' => SENHA_DA_SUITE]), [
    'Content-Type' => 'application/json',
]);
$tokenDaSuite = json_decode($login['corpo'], true)['data']['token'] ?? null;

if (!is_string($tokenDaSuite)) {
    fwrite(STDERR, "[suíte] não consegui entrar como " . EMAIL_DA_SUITE . " (HTTP {$login['status']}): {$login['corpo']}\n");
    exit(1);
}

define('TOKEN', $tokenDaSuite);

$testes = [
    'health' => 'testeHealth',
    'lista' => 'testeLista',
    'busca por nome' => 'testeBuscaPorNome',
    'criar' => 'testeCriar',
    'criar inválido' => 'testeCriarInvalido',
    'cpf repetido' => 'testeCpfRepetido',
    'buscar' => 'testeBuscar',
    'atualizar' => 'testeAtualizar',
    'remover' => 'testeRemover',
    'rota inexistente' => 'testeRotaInexistente',
    'rota antiga /pessoas' => 'testeRotaAntigaDePessoas',
    'método não permitido' => 'testeMetodoNaoPermitido',
    'json inválido' => 'testeJsonInvalido',
    'tipo de conteúdo' => 'testeTipoDeConteudo',
    'tipo de conteúdo sem caixa' => 'testeTipoDeConteudoSemCaixa',
    'id não numérico' => 'testeIdNaoNumerico',
    'cors' => 'testeCors',
    'conteúdo json' => 'testeConteudoJson',
    'médicos' => 'testeMedicos',
    'médico inválido' => 'testeMedicoInvalido',
    'crm repetido' => 'testeCrmRepetido',
    'médicos ativos' => 'testeMedicosAtivos',
    'especialidades' => 'testeEspecialidades',
    'médico id não numérico' => 'testeMedicoIdNaoNumerico',
    'consultas' => 'testeConsultas',
    'consulta inválida' => 'testeConsultaInvalida',
    'exclusões com consultas' => 'testeExclusoesComConsultas',
    'painel' => 'testePainelHttp',
    'login' => 'testeLoginHttp',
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

echo "\n" . count($testes) . " testes, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
