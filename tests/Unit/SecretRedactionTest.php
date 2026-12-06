<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use Pinga\Pinga;

/** A API key nunca aparece em print_r, var_dump, var_export, json_encode nem em mensagem de erro. */
final class SecretRedactionTest extends TestCase
{
    private const KEY = 'pg_test_secretsecret';

    /** @return iterable<string, array{0: \Closure(Pinga): string}> */
    public static function dumps(): iterable
    {
        yield 'print_r cliente' => [fn (Pinga $p) => print_r($p, true)];
        yield 'print_r recurso' => [fn (Pinga $p) => print_r($p->emails, true)];
        yield 'var_dump' => [function (Pinga $p): string {
            ob_start();
            var_dump($p, $p->emails);
            return (string) ob_get_clean();
        }];
        yield 'var_export' => [fn (Pinga $p) => var_export($p, true) . var_export($p->deliveries, true)];
        yield 'json_encode' => [fn (Pinga $p) => (string) json_encode([$p, $p->emails])];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dumps')]
    public function testDumpsDoNotContainApiKey(\Closure $dump): void
    {
        $pinga = $this->client([self::json(200, [])]);
        $out = $dump($pinga);
        self::assertStringNotContainsString(self::KEY, $out);
        self::assertStringNotContainsString('secretsecret', $out);
    }

    public function testClientStillAuthenticatesAfterDumps(): void
    {
        $pinga = $this->client([self::json(200, ['id' => 'd'])]);
        print_r($pinga, true);
        $pinga->deliveries->get('d');
        self::assertSame('Bearer ' . self::KEY, $this->request(0)->getHeaderLine('Authorization'));
    }

    /** @return iterable<string, array{0: string}> */
    public static function malformedKeys(): iterable
    {
        yield 'CRLF no meio' => ["pg_test_VAZA\r\nX-Injetado: 1"];
        yield 'newline no fim' => ["pg_test_VAZA\n"];
        yield 'espaço' => ['pg_test_VAZA x'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedKeys')]
    public function testMalformedKeyIsRejectedWithoutEchoingIt(string $key): void
    {
        try {
            new Pinga(['api_key' => $key]);
            self::fail('esperava InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString('VAZA', $e->getMessage());
            // Os frames do SDK no trace trazem a chave como SensitiveParameterValue.
            foreach ($e->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'Pinga\\') && !str_starts_with($frame['class'] ?? '', 'Pinga\\Tests\\')) {
                    self::assertStringNotContainsString('VAZA', print_r($frame['args'] ?? [], true));
                }
            }
        }
    }
}
