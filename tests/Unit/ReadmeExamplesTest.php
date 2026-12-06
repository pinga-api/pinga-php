<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Pinga\Pinga;
use PHPUnit\Framework\TestCase;

/** Extrai e executa cada bloco ```php do README, com HTTP simulado: bloco quebrado falha o teste. */
final class ReadmeExamplesTest extends TestCase
{
    private const SECRET = 'whsec_readme';

    /** @return list<string> */
    private static function blocks(): array
    {
        preg_match_all('/```php\n(.*?)```/s', (string) file_get_contents(__DIR__ . '/../../README.md'), $m);
        return array_map(
            static fn (string $b): string => preg_replace(['/^<\?php\s*/', '/^require __DIR__.*$/m', '/^\$pinga = new Pinga\\\\Pinga\(\);.*$/m'], '', $b),
            $m[1],
        );
    }

    /** @param array<string, mixed> $extra */
    private static function run(string $code, array $extra = []): void
    {
        $guzzle = new Client(['handler' => static fn () => Create::promiseFor(new Response(
            200,
            ['Content-Type' => 'application/json'],
            '{"data":[],"next_cursor":null,"delivery_id":"d1","id":"x"}',
        ))]);
        $pinga = new Pinga(['api_key' => 'pg_test_x', 'base_url' => 'https://api.test', 'http_client' => $guzzle]);
        $pedidoId = 1;
        $templateId = 't1';
        $resposta = ['delivery_id' => 'd1'];
        extract($extra);
        ob_start();
        try {
            eval($code);
        } finally {
            ob_end_clean();
        }
    }

    private static function webhookBlock(): string
    {
        foreach (self::blocks() as $b) {
            if (str_contains($b, 'constructEvent')) {
                return $b;
            }
        }
        self::fail('bloco de webhook não encontrado');
    }

    public function testBlocosNaoWebhookExecutam(): void
    {
        $n = 0;
        foreach (self::blocks() as $b) {
            if (str_contains($b, 'constructEvent')) {
                continue;
            }
            self::run($b);
            $n++;
        }
        self::assertGreaterThan(5, $n);
    }

    public function testBlocoQuebradoFalha(): void
    {
        $this->expectException(\Error::class);
        self::run('$pinga->metodoQueNaoExiste();');
    }

    public function testWebhookSemSegredoDaErroClaro(): void
    {
        putenv('PINGA_WEBHOOK_SECRET');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PINGA_WEBHOOK_SECRET');
        self::run(self::webhookBlock());
    }

    public function testWebhookComSegredoValidaAssinatura(): void
    {
        putenv('PINGA_WEBHOOK_SECRET=' . self::SECRET);
        try {
            $corpo = '{"type":"email.bounced"}';
            $t = time();
            $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] = "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$corpo}", self::SECRET);
            $code = str_replace("file_get_contents('php://input')", '$corpo', self::webhookBlock());
            $code = str_replace('// ...', '$bounced = true;', $code);
            self::run($code . "\nif (empty(\$bounced)) { throw new \\LogicException('assinatura recusada'); }", ['corpo' => $corpo]);
            $this->addToAssertionCount(1);
        } finally {
            putenv('PINGA_WEBHOOK_SECRET');
            unset($_SERVER['HTTP_X_WEBHOOK_SIGNATURE']);
        }
    }
}
