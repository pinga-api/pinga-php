<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use Pinga\Exception\WebhookVerificationException;
use Pinga\Webhook;

final class WebhookTest extends \PHPUnit\Framework\TestCase
{
    private const SECRET = 'whsec_novo';
    private const OLD = 'whsec_antigo';
    private const NOW = 1_760_000_000;
    private const PAYLOAD = '{"id":"evt_1","type":"email.delivered","created_at":"2026-12-05T00:00:00Z","data":{"delivery":null},"campo_novo":1}';

    private static function sign(string $payload, string $secret, int $t = self::NOW): string
    {
        return "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$payload}", $secret);
    }

    public function testValidSignature(): void
    {
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, self::sign(self::PAYLOAD, self::SECRET), self::SECRET, now: self::NOW));
        $event = Webhook::constructEvent(self::PAYLOAD, self::sign(self::PAYLOAD, self::SECRET), self::SECRET, now: self::NOW);
        self::assertSame('email.delivered', $event['type']);
    }

    public function testAcceptsAnyOfSeveralSecretsDuringRotation(): void
    {
        $signedWithOld = self::sign(self::PAYLOAD, self::OLD);
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, $signedWithOld, [self::SECRET, self::OLD], now: self::NOW));
        self::assertFalse(Webhook::verifySignature(self::PAYLOAD, $signedWithOld, [self::SECRET], now: self::NOW));
    }

    public function testAcceptsMultipleV1AndIgnoresUnknownSchemes(): void
    {
        $good = hash_hmac('sha256', self::NOW . '.' . self::PAYLOAD, self::SECRET);
        $header = 't=' . self::NOW . ',v1=' . str_repeat('0', 64) . ',v2=abc,v1=' . strtoupper($good);
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, $header, self::SECRET, now: self::NOW));
    }

    /** @return iterable<string, array{0: ?string, 1: string, 2?: int}> */
    public static function failures(): iterable
    {
        yield 'ausente' => [null, WebhookVerificationException::MISSING_SIGNATURE];
        yield 'vazia' => ['', WebhookVerificationException::MISSING_SIGNATURE];
        yield 'sem v1' => ['t=' . self::NOW, WebhookVerificationException::MALFORMED_SIGNATURE];
        yield 'sem t' => ['v1=' . str_repeat('a', 64), WebhookVerificationException::MALFORMED_SIGNATURE];
        yield 'hex curto' => ['t=' . self::NOW . ',v1=abc', WebhookVerificationException::MALFORMED_SIGNATURE];
        yield 'segredo errado' => [self::sign(self::PAYLOAD, 'whsec_outro'), WebhookVerificationException::SIGNATURE_MISMATCH];
        yield 'corpo alterado' => [self::sign(self::PAYLOAD . ' ', self::SECRET), WebhookVerificationException::SIGNATURE_MISMATCH];
        yield 'replay antigo' => [self::sign(self::PAYLOAD, self::SECRET, self::NOW - 301), WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE];
        yield 'futuro' => [self::sign(self::PAYLOAD, self::SECRET, self::NOW + 301), WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function testFailures(?string $header, string $reason): void
    {
        self::assertFalse(Webhook::verifySignature(self::PAYLOAD, $header, self::SECRET, now: self::NOW));
        try {
            Webhook::constructEvent(self::PAYLOAD, $header, self::SECRET, now: self::NOW);
            self::fail('esperava WebhookVerificationException');
        } catch (WebhookVerificationException $e) {
            self::assertSame($reason, $e->reason);
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
        }
    }

    public function testToleranceBoundaryAndCustomTolerance(): void
    {
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, self::sign(self::PAYLOAD, self::SECRET, self::NOW - 300), self::SECRET, now: self::NOW));
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, self::sign(self::PAYLOAD, self::SECRET, self::NOW - 600), self::SECRET, 900, self::NOW));
    }

    public function testEmptySecretListIsAnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Webhook::verifySignature(self::PAYLOAD, self::sign(self::PAYLOAD, self::SECRET), ['', ''], now: self::NOW);
    }

    public function testUsesConstantTimeComparison(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Webhook.php');
        self::assertStringContainsString('hash_equals(', $source);
        self::assertDoesNotMatchRegularExpression('/\$expected\s*===|===\s*\$expected/', $source);
    }
}
