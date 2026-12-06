<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Pinga\Pinga;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

/** Extrai e executa cada bloco ```php do README, com HTTP simulado: bloco quebrado falha o teste. */
final class ReadmeExamplesTest extends TestCase
{
    private const SECRET = 'whsec_readme';

    /**
     * Cada bloco ```php do markdown, com a linha ABSOLUTA em que o código começa. As substituições preservam a
     * quantidade de linhas, então a linha do eval() mapeia direto para o README.
     *
     * @return list<array{code: string, line: int}>
     */
    private static function blocks(?string $markdown = null): array
    {
        $markdown ??= (string) file_get_contents(__DIR__ . '/../../README.md');
        preg_match_all('/```php\n(.*?)```/s', $markdown, $m, PREG_OFFSET_CAPTURE);
        $blank = static fn (array $x): string => str_repeat("\n", substr_count($x[0], "\n"));
        $out = [];
        foreach ($m[1] as [$code, $offset]) {
            $code = preg_replace_callback(['/^<\?php\s*/', '/^require __DIR__.*$/m', '/^\$pinga = new Pinga\\\\Pinga\(\);.*$/m'], $blank, $code);
            $out[] = ['code' => $code, 'line' => substr_count($markdown, "\n", 0, $offset) + 1];
        }
        return $out;
    }

    /** Executa um bloco; ao falhar, a mensagem cita README.md:N (linha absoluta) e o índice do bloco. */
    private static function execBlock(array $block, int $index): void
    {
        try {
            self::exec($block['code']);
        } catch (\Throwable $e) {
            $rel = str_contains($e->getFile(), "eval()'d code") ? $e->getLine() - 1 : 0;
            throw new AssertionFailedError(sprintf(
                'README.md:%d (bloco #%d): %s: %s',
                $block['line'] + $rel,
                $index,
                $e::class,
                $e->getMessage(),
            ), 0, $e);
        }
    }

    /** Executa todos os blocos exceto o de webhook. @return int quantos rodaram */
    private static function execNaoWebhook(?string $markdown = null): int
    {
        $n = 0;
        foreach (self::blocks($markdown) as $i => $b) {
            if (!str_contains($b['code'], 'constructEvent')) {
                self::execBlock($b, $i + 1);
                $n++;
            }
        }
        return $n;
    }

    /** @param array<string, mixed> $extra */
    private static function exec(string $code, array $extra = []): void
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
            if (str_contains($b['code'], 'constructEvent')) {
                return $b['code'];
            }
        }
        self::fail('bloco de webhook não encontrado');
    }

    public function testBlocosNaoWebhookExecutam(): void
    {
        // README tem 7 blocos php; 1 é o de webhook, os outros 6 rodam aqui.
        self::assertSame(6, self::execNaoWebhook());
    }

    public function testFalhaCitaBlocoELinhaAbsolutaDoReadme(): void
    {
        // README sintético: o 2º bloco abre na linha 8; o método inexistente está na linha 11.
        $readme = implode("\n", [
            '# Fixture',                    // 1
            '',                             // 2
            '```php',                       // 3
            '<?php',                        // 4
            '$ok = true;',                  // 5 (executa sem erro)
            '```',                          // 6
            'texto',                        // 7
            '```php',                       // 8
            '<?php',                        // 9
            '$x = 1;',                      // 10
            '$pinga->metodoQueNaoExiste();', // 11
            '```',                          // 12
        ]);
        try {
            self::execNaoWebhook($readme);
            self::fail('deveria falhar');
        } catch (AssertionFailedError $e) {
            self::assertStringContainsString('README.md:11 ', $e->getMessage());
            self::assertStringContainsString('(bloco #2)', $e->getMessage());
        }
    }

    public function testBlocoQuebradoFalha(): void
    {
        $this->expectException(\Error::class);
        self::exec('$pinga->metodoQueNaoExiste();');
    }

    public function testWebhookSemSegredoDaErroClaro(): void
    {
        $original = getenv('PINGA_WEBHOOK_SECRET');
        putenv('PINGA_WEBHOOK_SECRET');
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('PINGA_WEBHOOK_SECRET');
            self::exec(self::webhookBlock());
        } finally {
            self::restaurarSegredo($original);
        }
    }

    public function testWebhookComAssinaturaValidaResponde204(): void
    {
        $corpo = '{"type":"email.bounced"}';
        $t = time();
        $assinatura = "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$corpo}", self::SECRET);
        self::assertSame(204, $this->rodarWebhook($corpo, $assinatura, true));
    }

    public function testWebhookComAssinaturaInvalidaResponde400(): void
    {
        self::assertSame(400, $this->rodarWebhook('{"type":"email.bounced"}', 't=1,v1=invalida', false));
    }

    /** Roda o bloco de webhook do README e devolve o status HTTP que ele definiu. */
    private function rodarWebhook(string $corpo, string $assinatura, bool $esperaEvento): int|false
    {
        $original = getenv('PINGA_WEBHOOK_SECRET');
        $this->addTeardown(fn () => self::restaurarSegredo($original));
        putenv('PINGA_WEBHOOK_SECRET=' . self::SECRET);
        $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] = $assinatura;
        $code = str_replace("file_get_contents('php://input')", '$corpo', self::webhookBlock());
        $code = str_replace('// ...', '$bounced = true;', $code);
        self::exec($code . "\nif (" . ($esperaEvento ? '' : '!') . "empty(\$bounced)) { throw new \\LogicException('ramo errado'); }", ['corpo' => $corpo]);
        return http_response_code();
    }

    private mixed $serverOriginal = null;
    private int|false $statusOriginal = false;
    /** @var list<callable> */
    private array $teardowns = [];

    private function addTeardown(callable $f): void
    {
        $this->teardowns[] = $f;
    }

    protected function setUp(): void
    {
        $this->serverOriginal = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? null;
        $this->statusOriginal = http_response_code();
    }

    protected function tearDown(): void
    {
        foreach ($this->teardowns as $f) {
            $f();
        }
        $this->teardowns = [];
        if ($this->serverOriginal === null) {
            unset($_SERVER['HTTP_X_WEBHOOK_SIGNATURE']);
        } else {
            $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] = $this->serverOriginal;
        }
        // Sem status prévio (CLI), 200 é o equivalente a "não definido".
        http_response_code($this->statusOriginal === false ? 200 : $this->statusOriginal);
    }

    private static function restaurarSegredo(string|false $original): void
    {
        putenv($original === false ? 'PINGA_WEBHOOK_SECRET' : 'PINGA_WEBHOOK_SECRET=' . $original);
    }
}
