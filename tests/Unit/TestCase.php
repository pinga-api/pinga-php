<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Pinga\Pinga;
use Psr\Http\Message\RequestInterface;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var list<array{request: RequestInterface}> */
    protected array $history = [];
    /** @var list<int> */
    protected array $sleeps = [];

    /** @param list<Response|\Throwable> $responses @param array<string, mixed> $options */
    protected function client(array $responses, array $options = []): Pinga
    {
        $this->history = [];
        $this->sleeps = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        return new Pinga($options + [
            'api_key' => 'pg_test_secretsecret',
            'base_url' => 'https://api.test',
            'http_client' => new Client(['handler' => $stack]),
            'sleep' => function (int $ms): void {
                $this->sleeps[] = $ms;
            },
        ]);
    }

    /** @param array<string, mixed>|list<mixed> $body @param array<string, string> $headers */
    protected static function json(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_THROW_ON_ERROR));
    }

    protected function request(int $index): RequestInterface
    {
        return $this->history[$index]['request'];
    }
}
