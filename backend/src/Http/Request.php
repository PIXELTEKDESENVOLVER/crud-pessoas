<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\HttpException;
use JsonException;

/**
 * Encapsula os dados da requisição HTTP, evitando uso direto de $_SERVER
 * e php://input espalhado pelo código.
 */
final class Request
{
    /**
     * @param array<string, string> $headers
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $headers,
        private readonly string $rawBody,
        /** @var array<string, mixed> */
        private readonly array $query = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path === '/' ? $path : rtrim($path, '/'),
            self::headersFromServer($_SERVER),
            (string) file_get_contents('php://input'),
            self::queryDe($uri),
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Parâmetro da query string já decodificado; null se ausente ou se não for texto (ex.: busca[]=). */
    public function query(string $nome): ?string
    {
        $valor = $this->query[$nome] ?? null;

        return is_string($valor) ? $valor : null;
    }

    /** @return array<string, mixed> */
    private static function queryDe(string $uri): array
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        return $query;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * O token de "Authorization: Bearer <token>" (5.5); null sem cabeçalho,
     * com outro esquema ou com o token vazio.
     */
    public function bearer(): ?string
    {
        $valor = $this->header('authorization') ?? '';

        return preg_match('/^Bearer\s+(\S+)\s*$/i', $valor, $partes) === 1 ? $partes[1] : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $this->exigirJson();

        if (trim($this->rawBody) === '') {
            return [];
        }

        try {
            $decoded = json_decode($this->rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'invalid_json', 'O corpo da requisição não é um JSON válido.');
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Recusa corpo que não foi anunciado como JSON.
     * 415 e não 400: o texto pode estar perfeito, o tipo é que não foi dito.
     */
    private function exigirJson(): void
    {
        $tipo = $this->headers['content-type'] ?? '';

        if (stripos($tipo, 'application/json') === false) {
            throw new HttpException(
                415,
                'unsupported_media_type',
                'Envie o corpo com Content-Type: application/json.',
            );
        }
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function headersFromServer(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (!str_starts_with($key, 'HTTP_')) {
                continue;
            }

            $name = strtolower(str_replace('_', '-', substr($key, 5)));
            $headers[$name] = (string) $value;
        }

        // O Apache, ao reescrever para index.php, entrega o cabeçalho com prefixo REDIRECT_.
        if (!isset($headers['authorization']) && isset($server['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['authorization'] = (string) $server['REDIRECT_HTTP_AUTHORIZATION'];
        }

        if (isset($server['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $server['CONTENT_TYPE'];
        }

        return $headers;
    }
}
