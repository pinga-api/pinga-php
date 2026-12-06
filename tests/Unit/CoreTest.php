<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Pinga\Exception\PingaException;
use Pinga\Exception\SdkErrorType;
use Pinga\HttpClient;
use Pinga\Pinga;
use Pinga\RequestOptions;
use Pinga\Version;

final class CoreTest extends TestCase
{
    private const SEND = ['template' => ['slug' => 'boas_vindas'], 'recipient' => ['email' => 'ana@exemplo.com.br']];

    public function testAuthUserAgentAndJsonBody(): void
    {
        $pinga = $this->client([self::json(202, ['delivery_id' => 'd_1', 'status' => 'queued'])]);
        $result = $pinga->emails->send(self::SEND);

        self::assertSame('d_1', $result['delivery_id']);
        $req = $this->request(0);
        self::assertSame('POST', $req->getMethod());
        self::assertSame('https://api.test/v1/emails', (string) $req->getUri());
        self::assertSame('Bearer pg_test_secretsecret', $req->getHeaderLine('Authorization'));
        self::assertStringStartsWith('pinga-php/' . Version::VERSION, $req->getHeaderLine('User-Agent'));
        self::assertSame('application/json', $req->getHeaderLine('Content-Type'));
        self::assertSame(self::SEND, json_decode((string) $req->getBody(), true));
    }

    public function testApiKeyFromEnvironment(): void
    {
        putenv('PINGA_API_KEY=pg_test_fromenv');
        try {
            $http = new HttpClient(['base_url' => 'https://api.test']);
            self::assertSame('https://api.test', $http->baseUrl);
        } finally {
            putenv('PINGA_API_KEY');
        }
    }

    public function testMissingApiKeyFails(): void
    {
        putenv('PINGA_API_KEY');
        $this->expectException(\InvalidArgumentException::class);
        new Pinga([]);
    }

    public function testUnknownResponseFieldsAreIgnored(): void
    {
        $pinga = $this->client([self::json(200, ['id' => 'd_1', 'status' => 'sent', 'campo_novo' => ['x' => 1]])]);
        $delivery = $pinga->deliveries->get('d_1');
        self::assertSame('sent', $delivery['status']);
    }

    public function testGeneratesIdempotencyKeyAndReusesItAcrossRetries(): void
    {
        $pinga = $this->client([
            new Response(503),
            self::json(429, ['type' => 'https://pinga.api.br/errors/rate-limited'], ['Retry-After' => '2']),
            self::json(202, ['delivery_id' => 'd_1']),
        ]);
        $pinga->emails->send(self::SEND);

        self::assertCount(3, $this->history);
        $keys = array_map(fn ($h) => $h['request']->getHeaderLine('Idempotency-Key'), $this->history);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $keys[0]);
        self::assertSame([$keys[0], $keys[0], $keys[0]], $keys);
        // 1ª espera: backoff (250..500 ms); 2ª: Retry-After de 2 s.
        self::assertGreaterThanOrEqual(250, $this->sleeps[0]);
        self::assertLessThanOrEqual(500, $this->sleeps[0]);
        self::assertSame(2000, $this->sleeps[1]);
    }

    public function testEachLogicalCallGetsItsOwnKey(): void
    {
        $pinga = $this->client([self::json(202, []), self::json(202, [])]);
        $pinga->emails->send(self::SEND);
        $pinga->emails->send(self::SEND);
        self::assertNotSame($this->request(0)->getHeaderLine('Idempotency-Key'), $this->request(1)->getHeaderLine('Idempotency-Key'));
    }

    public function testCallerIdempotencyKeyWins(): void
    {
        $pinga = $this->client([self::json(202, []), self::json(202, [])]);
        $pinga->emails->send(self::SEND, ['idempotency_key' => 'pedido-1-recibo']);
        $pinga->emails->send(self::SEND, new RequestOptions(idempotencyKey: 'pedido-2-recibo'));
        self::assertSame('pedido-1-recibo', $this->request(0)->getHeaderLine('Idempotency-Key'));
        self::assertSame('pedido-2-recibo', $this->request(1)->getHeaderLine('Idempotency-Key'));
    }

    public function testIdempotencyKeyRejectedOnNonIdempotentOperation(): void
    {
        $pinga = $this->client([]);
        $this->expectException(\InvalidArgumentException::class);
        $pinga->webhooks->create(['url' => 'https://x.test'], ['idempotency_key' => 'k']);
    }

    public function testNonIdempotentWriteIsNotRetriedAndSendsNoKey(): void
    {
        $pinga = $this->client([new Response(503), self::json(201, [])]);
        try {
            $pinga->webhooks->create(['url' => 'https://x.test']);
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(503, $e->status);
        }
        self::assertCount(1, $this->history);
        self::assertFalse($this->request(0)->hasHeader('Idempotency-Key'));
    }

    public function testGetIsRetriedOnNetworkErrorWithBackoff(): void
    {
        $pinga = $this->client([
            new ConnectException('cURL error 7: Failed to connect', new Request('GET', 'https://api.test')),
            new ConnectException('cURL error 7: Failed to connect', new Request('GET', 'https://api.test')),
            self::json(200, ['id' => 'd_1']),
        ]);
        self::assertSame('d_1', $pinga->deliveries->get('d_1')['id']);
        self::assertCount(3, $this->history);
        self::assertCount(2, $this->sleeps);
        self::assertGreaterThanOrEqual(500, $this->sleeps[1]);
        self::assertLessThanOrEqual(1000, $this->sleeps[1]);
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $pinga = $this->client([new Response(500), new Response(500), new Response(500), new Response(500)]);
        try {
            $pinga->deliveries->get('d_1');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(500, $e->status);
        }
        self::assertCount(3, $this->history);
    }

    public function testPerCallMaxRetriesZero(): void
    {
        $pinga = $this->client([new Response(500), new Response(200)]);
        $this->expectException(PingaException::class);
        try {
            $pinga->deliveries->get('d_1', ['max_retries' => 0]);
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testRetryAfterTooLongIsNotAwaited(): void
    {
        $pinga = $this->client([new Response(429, ['Retry-After' => '3600']), new Response(200)]);
        $this->expectException(PingaException::class);
        try {
            $pinga->deliveries->get('d_1');
        } finally {
            self::assertCount(1, $this->history);
            self::assertSame([], $this->sleeps);
        }
    }

    public function testRetriesIdempotencyInProgressConflict(): void
    {
        $pinga = $this->client([
            self::json(409, ['type' => 'https://pinga.api.br/errors/idempotency-in-progress']),
            self::json(202, ['delivery_id' => 'd_1']),
        ]);
        self::assertSame('d_1', $pinga->emails->send(self::SEND)['delivery_id']);
        self::assertCount(2, $this->history);
    }

    public function testDoesNotRetryOther4xx(): void
    {
        $pinga = $this->client([self::json(409, ['type' => 'https://pinga.api.br/errors/conflict']), self::json(202, [])]);
        $this->expectException(PingaException::class);
        try {
            $pinga->emails->send(self::SEND);
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testProblemDetailsBecomePingaException(): void
    {
        $pinga = $this->client([self::json(422, [
            'type' => 'https://pinga.api.br/errors/validation',
            'title' => 'Dados inválidos',
            'status' => 422,
            'detail' => 'recipient.email inválido',
            'trace_id' => 'trace-123',
            'error' => 'template_variables_missing',
            'errors' => ['recipient.email' => ['formato inválido']],
            'variable_errors' => [['variable' => 'nome', 'reason' => 'missing']],
            'campo_novo' => true,
        ])]);
        try {
            $pinga->emails->send(self::SEND);
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(422, $e->status);
            self::assertSame('https://pinga.api.br/errors/validation', $e->type);
            self::assertSame('Dados inválidos', $e->title);
            self::assertSame('trace-123', $e->traceId);
            self::assertSame('template_variables_missing', $e->errorCode);
            self::assertSame(['recipient.email' => ['formato inválido']], $e->errors);
            self::assertSame('nome', $e->variableErrors[0]['variable']);
            self::assertSame('422 Dados inválidos: recipient.email inválido', $e->getMessage());
        }
    }

    public function testNonJsonErrorBody(): void
    {
        $pinga = $this->client([new Response(502, [], '<html>bad gateway</html>')], ['max_retries' => 0]);
        try {
            $pinga->deliveries->get('d_1');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(502, $e->status);
            self::assertSame('about:blank', $e->type);
            self::assertSame('<html>bad gateway</html>', $e->detail);
        }
    }

    public function testInvalidJsonOnSuccess(): void
    {
        $pinga = $this->client([new Response(200, [], 'não é json')]);
        try {
            $pinga->deliveries->get('d_1');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(SdkErrorType::INVALID_RESPONSE, $e->type);
        }
    }

    public function testConnectionErrorAfterRetries(): void
    {
        $fail = fn () => new ConnectException('cURL error 6: Could not resolve host', new Request('GET', 'https://api.test'));
        $pinga = $this->client([$fail(), $fail(), $fail()]);
        try {
            $pinga->deliveries->get('d_1');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(0, $e->status);
            self::assertSame(SdkErrorType::CONNECTION, $e->type);
        }
    }

    public function testTimeoutIsReported(): void
    {
        $pinga = $this->client([new ConnectException('cURL error 28: Operation timed out', new Request('GET', 'https://api.test'))], ['max_retries' => 0]);
        try {
            $pinga->deliveries->get('d_1');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(SdkErrorType::TIMEOUT, $e->type);
        }
    }

    public function testApiKeyNeverInErrorMessage(): void
    {
        $pinga = $this->client([self::json(401, ['type' => 'https://pinga.api.br/errors/unauthorized', 'title' => 'Não autorizado'])]);
        try {
            $pinga->deliveries->get('d_1');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertStringNotContainsString('pg_test_secretsecret', $e->getMessage());
            self::assertStringNotContainsString('pg_test_secretsecret', print_r($e->headers, true));
            self::assertStringNotContainsString('pg_test_secretsecret', (string) $e);
        }
    }

    public function testCallerCannotOverrideAuthorization(): void
    {
        $pinga = $this->client([self::json(200, [])], ['default_headers' => ['Authorization' => 'Bearer outra', 'X-Extra' => '1']]);
        $pinga->deliveries->get('d_1', ['headers' => ['Authorization' => 'Bearer mais-outra']]);
        self::assertSame('Bearer pg_test_secretsecret', $this->request(0)->getHeaderLine('Authorization'));
        self::assertSame('1', $this->request(0)->getHeaderLine('X-Extra'));
    }

    public function testPathAndQueryEncoding(): void
    {
        $pinga = $this->client([new Response(204), self::json(200, ['data' => [], 'has_more' => false])]);
        $pinga->suppressions->delete('ana+teste@exemplo.com.br');
        $pinga->deliveries->list(['status' => ['bounced', 'failed'], 'include_test' => true, 'limit' => 10, 'ignored' => null]);
        self::assertSame('https://api.test/v1/suppressions/ana%2Bteste%40exemplo.com.br', (string) $this->request(0)->getUri());
        self::assertSame('status=bounced&status=failed&include_test=true&limit=10', $this->request(1)->getUri()->getQuery());
    }

    public function testMissingPathParameter(): void
    {
        $pinga = $this->client([]);
        $this->expectException(\InvalidArgumentException::class);
        $pinga->deliveries->get('');
    }

    public function testParseRetryAfter(): void
    {
        self::assertNull(HttpClient::parseRetryAfter(null));
        self::assertNull(HttpClient::parseRetryAfter('lixo'));
        self::assertSame(1500, HttpClient::parseRetryAfter('1.5'));
        self::assertSame(10000, HttpClient::parseRetryAfter('Thu, 01 Jan 1970 00:00:20 GMT', 10000));
        self::assertSame(0, HttpClient::parseRetryAfter('Thu, 01 Jan 1970 00:00:01 GMT', 10000));
    }

    public function testBackoffIsBoundedWithJitter(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $ceiling = min(8000, 500 * 2 ** $attempt);
            $ms = HttpClient::backoffMs($attempt);
            self::assertGreaterThanOrEqual($ceiling / 2, $ms);
            self::assertLessThanOrEqual($ceiling, $ms);
        }
    }

    public function testUnknownCallOptionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RequestOptions::from(['idempotencyKey' => 'camelCase errado']);
    }
}
