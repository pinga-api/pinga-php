<?php

declare(strict_types=1);

namespace Pinga;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use Pinga\Exception\PingaException;
use Pinga\Exception\SdkErrorType;

/**
 * Transporte HTTP do SDK: autenticação, idempotência, retentativa e tradução de erros.
 *
 * @internal Use `Pinga\Pinga`. A assinatura pode mudar entre versões menores.
 */
final class HttpClient
{
    public const DEFAULT_BASE_URL = 'https://api.pinga.api.br';
    public const DEFAULT_TIMEOUT = 30.0;
    public const DEFAULT_MAX_RETRIES = 2;
    private const BASE_DELAY_MS = 500;
    private const MAX_DELAY_MS = 8000;
    /** `Retry-After` acima disso não é esperado: o erro sobe para o chamador decidir. */
    private const MAX_RETRY_AFTER_MS = 60000;
    private const IDEMPOTENCY_IN_PROGRESS = 'https://pinga.api.br/errors/idempotency-in-progress';

    public readonly string $baseUrl;
    /**
     * API key por instância, fora das propriedades do objeto: `print_r`, `var_dump`, `var_export`
     * e `serialize` não alcançam propriedade estática.
     *
     * @var \WeakMap<self, string>|null
     */
    private static ?\WeakMap $apiKeys = null;
    private readonly int $maxRetries;
    private readonly float $timeout;
    private readonly ClientInterface $http;
    /** @var array<string, string> */
    private readonly array $defaultHeaders;
    /** @var \Closure(int): void */
    private readonly \Closure $sleep;

    /**
     * @param array{
     *     api_key?: string|null,
     *     base_url?: string|null,
     *     max_retries?: int|null,
     *     timeout?: float|int|null,
     *     http_client?: ClientInterface|null,
     *     default_headers?: array<string, string>|null,
     *     sleep?: callable(int): void|null,
     * } $options
     */
    public function __construct(#[\SensitiveParameter] array $options = [])
    {
        $apiKey = $options['api_key'] ?? self::env('PINGA_API_KEY');
        if ($apiKey === null || $apiKey === '') {
            throw new \InvalidArgumentException('API key ausente: passe `api_key` ao criar o cliente ou defina PINGA_API_KEY.');
        }
        // Valida antes de montar o header: o Guzzle ecoa o valor de um header inválido na mensagem
        // de erro, e a chave nunca pode aparecer em mensagem.
        if (preg_match('/\A[\x21-\x7E]+\z/', $apiKey) !== 1) {
            throw new \InvalidArgumentException('API key malformada: esperado texto ASCII visível, sem espaço nem quebra de linha.');
        }
        self::$apiKeys ??= new \WeakMap();
        self::$apiKeys[$this] = $apiKey;
        $this->baseUrl = rtrim($options['base_url'] ?? self::env('PINGA_BASE_URL') ?? self::DEFAULT_BASE_URL, '/');
        $this->maxRetries = $options['max_retries'] ?? self::DEFAULT_MAX_RETRIES;
        $this->timeout = (float) ($options['timeout'] ?? self::DEFAULT_TIMEOUT);
        $this->http = $options['http_client'] ?? new GuzzleClient();
        $this->defaultHeaders = $options['default_headers'] ?? [];
        $sleep = $options['sleep'] ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
        $this->sleep = \Closure::fromCallable($sleep);
    }

    /**
     * @param array{path?: array<string, string|int>, query?: array<string, mixed>, body?: mixed, options?: RequestOptions|array<string, mixed>|null} $args
     */
    public function request(string $operationId, array $args = []): mixed
    {
        $spec = Operations::ALL[$operationId] ?? throw new \InvalidArgumentException("Operação desconhecida: {$operationId}");
        $options = RequestOptions::from($args['options'] ?? null);

        if ($options->idempotencyKey !== null && !$spec['idempotent']) {
            throw new \InvalidArgumentException("A operação {$operationId} não aceita Idempotency-Key.");
        }

        $url = $this->buildUrl($spec['path'], $args['path'] ?? [], $args['query'] ?? []);
        $headers = array_merge(
            ['Accept' => 'application/json', 'User-Agent' => 'pinga-php/' . Version::VERSION . ' php/' . PHP_VERSION],
            $this->defaultHeaders,
            $options->headers,
        );
        $apiKey = self::$apiKeys[$this] ?? throw new \LogicException('Cliente sem API key (objeto desserializado?): crie um novo.');
        $headers['Authorization'] = 'Bearer ' . $apiKey;
        // Uma chave por chamada lógica, decidida antes do laço: toda retentativa reusa a mesma, e é
        // isso que impede o reenvio de virar um segundo email.
        if ($spec['idempotent']) {
            $headers['Idempotency-Key'] = $options->idempotencyKey ?? self::uuid4();
        }
        $body = null;
        if (array_key_exists('body', $args) && $args['body'] !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($args['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $retryable = $spec['method'] === 'GET' || $spec['idempotent'];
        $maxRetries = $retryable ? max(0, $options->maxRetries ?? $this->maxRetries) : 0;
        $timeout = $options->timeout ?? $this->timeout;

        for ($attempt = 0; ; $attempt++) {
            $canRetry = $attempt < $maxRetries;
            try {
                $response = $this->http->send(
                    new Request($spec['method'], $url, $headers, $body),
                    ['http_errors' => false, 'timeout' => $timeout, 'connect_timeout' => $timeout, 'allow_redirects' => false],
                );
            } catch (GuzzleException $e) {
                $error = self::networkError($e, $timeout);
                if ($canRetry) {
                    ($this->sleep)(self::backoffMs($attempt));
                    continue;
                }
                throw $error;
            }

            $text = (string) $response->getBody();
            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return self::parseSuccess($status, $text, $response->getHeaders());
            }

            $error = PingaException::fromResponse($response, $text);
            if ($canRetry && self::shouldRetry($error)) {
                $retryAfter = self::parseRetryAfter($response->getHeaderLine('Retry-After'));
                if ($retryAfter === null || $retryAfter <= self::MAX_RETRY_AFTER_MS) {
                    ($this->sleep)($retryAfter ?? self::backoffMs($attempt));
                    continue;
                }
            }
            throw $error;
        }
    }

    /**
     * Listagem paginada: devolve a primeira página; as seguintes são buscadas com o cursor da anterior.
     *
     * @param array{path?: array<string, string|int>, query?: array<string, mixed>, options?: RequestOptions|array<string, mixed>|null} $args
     */
    public function paginate(string $operationId, array $args = []): Page
    {
        $query = $args['query'] ?? [];
        $cursor = $query['cursor'] ?? null;
        unset($query['cursor']);
        $fetch = function (?string $next) use ($operationId, $args, $query): array {
            $response = $this->request($operationId, ['query' => $query + ['cursor' => $next]] + $args);
            return is_array($response) ? $response : [];
        };
        return new Page($fetch($cursor), $fetch);
    }

    /**
     * `print_r`, `var_dump` e `var_export` nunca mostram a API key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'apiKey' => '[REDACTED]',
            'maxRetries' => $this->maxRetries,
            'timeout' => $this->timeout,
        ];
    }

    /** Backoff exponencial com jitter: metade fixa, metade aleatória. Em milissegundos. */
    public static function backoffMs(int $attempt): int
    {
        $ceiling = min(self::MAX_DELAY_MS, self::BASE_DELAY_MS * (2 ** $attempt));
        return (int) ($ceiling / 2 + mt_rand(0, (int) ($ceiling / 2)));
    }

    /** `Retry-After` em segundos ou como data HTTP. Devolve milissegundos. */
    public static function parseRetryAfter(?string $value, ?int $nowMs = null): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d+(\.\d+)?$/', $value) === 1) {
            return (int) ceil(((float) $value) * 1000);
        }
        $date = strtotime($value);
        if ($date === false) {
            return null;
        }
        $nowMs ??= (int) floor(microtime(true) * 1000);
        return max(0, $date * 1000 - $nowMs);
    }

    /** @param array<string, string|int> $pathParams @param array<string, mixed> $query */
    private function buildUrl(string $template, array $pathParams, array $query): string
    {
        $path = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use ($pathParams): string {
            $value = $pathParams[$m[1]] ?? null;
            if ($value === null || $value === '') {
                throw new \InvalidArgumentException("Parâmetro de path ausente: {$m[1]}");
            }
            return rawurlencode((string) $value);
        }, $template);

        $parts = [];
        foreach ($query as $key => $raw) {
            if ($raw === null) {
                continue;
            }
            foreach (is_array($raw) ? $raw : [$raw] as $value) {
                $parts[] = rawurlencode((string) $key) . '=' . rawurlencode(self::queryValue($value));
            }
        }
        return $this->baseUrl . $path . ($parts ? '?' . implode('&', $parts) : '');
    }

    private static function queryValue(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::RFC3339_EXTENDED),
            default => (string) $value,
        };
    }

    /** @param array<string, list<string>> $headers */
    private static function parseSuccess(int $status, string $text, array $headers): mixed
    {
        if ($status === 204 || $text === '') {
            return null;
        }
        $parsed = PingaException::tryParseJson($text);
        if ($parsed === null) {
            throw new PingaException(
                status: $status,
                type: SdkErrorType::INVALID_RESPONSE,
                title: 'Resposta da API não é JSON válido',
                headers: $headers,
                body: mb_substr($text, 0, 500),
            );
        }
        return $parsed;
    }

    private static function shouldRetry(PingaException $error): bool
    {
        if ($error->status === 429 || $error->status >= 500) {
            return true;
        }
        // A primeira tentativa com esta chave ainda está em andamento no servidor: esperar e repetir
        // devolve a resposta dela, sem segundo efeito.
        return $error->status === 409 && $error->type === self::IDEMPOTENCY_IN_PROGRESS;
    }

    private static function networkError(GuzzleException $e, float $timeout): PingaException
    {
        $message = $e->getMessage();
        $timedOut = str_contains($message, 'cURL error 28') || stripos($message, 'timed out') !== false;
        if ($timedOut) {
            return new PingaException(status: 0, type: SdkErrorType::TIMEOUT, title: sprintf('Sem resposta em %.1f s', $timeout), previous: $e);
        }
        return new PingaException(
            status: 0,
            type: SdkErrorType::CONNECTION,
            title: 'Falha de conexão com a API',
            detail: $message,
            previous: $e,
        );
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private static function env(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
        return is_string($value) && $value !== '' ? $value : null;
    }
}
