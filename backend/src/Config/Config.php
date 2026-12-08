<?php

declare(strict_types=1);

namespace App\Config;

use App\Database\ConfiguracaoBanco;
use App\Tempo\Relogio;
use App\Tempo\RelogioDoSistema;
use App\Tempo\RelogioFixo;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Adaptador das variáveis de ambiente. Só o Bootstrap e os scripts de bin/
 * leem daqui; o resto do código recebe os valores já prontos.
 */
final class Config
{
    /**
     * DB_DRIVER=sqlite (padrão) usa DB_PATH; DB_DRIVER=mysql usa DB_HOST,
     * DB_PORT, DB_NAME, DB_USER e DB_PASSWORD.
     */
    public static function banco(): ConfiguracaoBanco
    {
        $driver = self::ler('DB_DRIVER', 'sqlite');

        return match ($driver) {
            'sqlite' => ConfiguracaoBanco::sqlite(self::ler('DB_PATH', dirname(__DIR__, 2) . '/var/clinica.sqlite')),
            'mysql' => self::mysql(),
            default => throw new InvalidArgumentException('DB_DRIVER desconhecido: ' . $driver . '.'),
        };
    }

    /**
     * Relógio da aplicação. RELOGIO_FIXO só vale com APP_ENV=teste: em
     * qualquer outro ambiente a variável é ignorada, para nunca congelar a
     * hora de um sistema de verdade por engano.
     */
    public static function relogio(): Relogio
    {
        $fixo = self::ler('RELOGIO_FIXO', '');

        if (self::ler('APP_ENV', '') === 'teste' && $fixo !== '') {
            return new RelogioFixo(new DateTimeImmutable($fixo, new DateTimeZone(RelogioDoSistema::FUSO)));
        }

        return new RelogioDoSistema();
    }

    private static function mysql(): ConfiguracaoBanco
    {
        $host = self::ler('DB_HOST', '');
        $nome = self::ler('DB_NAME', '');
        $usuario = self::ler('DB_USER', '');

        if ($host === '' || $nome === '' || $usuario === '') {
            throw new InvalidArgumentException('Com DB_DRIVER=mysql, DB_HOST, DB_NAME e DB_USER são obrigatórios.');
        }

        return ConfiguracaoBanco::mysql($host, (int) self::ler('DB_PORT', '3306'), $nome, $usuario, self::ler('DB_PASSWORD', ''));
    }

    private static function ler(string $nome, string $padrao): string
    {
        $valor = getenv($nome);

        return is_string($valor) && trim($valor) !== '' ? trim($valor) : $padrao;
    }

    /**
     * Origens autorizadas a chamar a API pelo navegador (CORS).
     *
     * @return string[]
     */
    public static function corsAllowedOrigins(): array
    {
        $value = getenv('CORS_ALLOWED_ORIGINS');

        if (!is_string($value) || trim($value) === '') {
            return ['http://localhost:8080', 'http://127.0.0.1:8080'];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
