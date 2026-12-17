<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use Pinga\EmailValidation;
use Pinga\Exception\PingaException;

/** `emails->validate()`: resposta tipada, sem Idempotency-Key, recusa como retorno e 422 como exceção. */
final class EmailValidationTest extends TestCase
{
    public function testDeliverable(): void
    {
        $pinga = $this->client([self::json(200, [
            'email' => 'ana@exemplo.com.br',
            'result' => 'deliverable',
            'reason' => null,
            'suggestion' => null,
        ])]);

        $validation = $pinga->emails->validate('ana@exemplo.com.br');

        self::assertInstanceOf(EmailValidation::class, $validation);
        self::assertSame('ana@exemplo.com.br', $validation->email);
        self::assertSame(EmailValidation::RESULT_DELIVERABLE, $validation->result);
        self::assertTrue($validation->isDeliverable());
        self::assertFalse($validation->isUndeliverable());
        self::assertNull($validation->reason);
        self::assertNull($validation->suggestion);

        $req = $this->request(0);
        self::assertSame('POST', $req->getMethod());
        self::assertSame('/v1/emails/validate', $req->getUri()->getPath());
        self::assertSame('{"email":"ana@exemplo.com.br"}', (string) $req->getBody());
        self::assertSame('application/json', $req->getHeaderLine('Content-Type'));
        self::assertFalse($req->hasHeader('Idempotency-Key'));
    }

    public function testUndeliverableWithSuggestionIsAReturnNotAnException(): void
    {
        $pinga = $this->client([self::json(200, [
            'email' => 'ana@gmial.com',
            'result' => 'undeliverable',
            'reason' => 'likely_typo',
            'suggestion' => 'ana@gmail.com',
        ])]);

        $validation = $pinga->emails->validate('ana@gmial.com');

        self::assertSame(EmailValidation::RESULT_UNDELIVERABLE, $validation->result);
        self::assertTrue($validation->isUndeliverable());
        self::assertSame(EmailValidation::REASON_LIKELY_TYPO, $validation->reason);
        self::assertSame('ana@gmail.com', $validation->suggestion);
    }

    public function testUndeliverableDomainWithoutSuggestion(): void
    {
        $pinga = $this->client([self::json(200, [
            'email' => 'ana@dominio-sem-mx.com.br',
            'result' => 'undeliverable',
            'reason' => 'undeliverable_domain',
            'suggestion' => null,
        ])]);

        $validation = $pinga->emails->validate('ana@dominio-sem-mx.com.br');

        self::assertSame(EmailValidation::REASON_UNDELIVERABLE_DOMAIN, $validation->reason);
        self::assertNull($validation->suggestion);
    }

    public function testUnknown(): void
    {
        $pinga = $this->client([self::json(200, [
            'email' => 'ana@exemplo.com.br',
            'result' => 'unknown',
            'reason' => null,
            'suggestion' => null,
        ])]);

        $validation = $pinga->emails->validate('ana@exemplo.com.br');

        self::assertSame(EmailValidation::RESULT_UNKNOWN, $validation->result);
        self::assertFalse($validation->isDeliverable());
        self::assertFalse($validation->isUndeliverable());
    }

    public function testNewResultValueFromApiDoesNotThrow(): void
    {
        $pinga = $this->client([self::json(200, [
            'email' => 'ana@exemplo.com.br',
            'result' => 'risky',
            'reason' => 'mailbox_full',
            'suggestion' => null,
            'score' => 0.4,
        ])]);

        $validation = $pinga->emails->validate('ana@exemplo.com.br');

        self::assertSame('risky', $validation->result);
        self::assertSame('mailbox_full', $validation->reason);
        self::assertFalse($validation->isDeliverable());
    }

    public function testMissingFieldsFallBackInsteadOfThrowing(): void
    {
        $pinga = $this->client([self::json(200, ['result' => 42])]);

        $validation = $pinga->emails->validate('ana@exemplo.com.br');

        self::assertSame('ana@exemplo.com.br', $validation->email);
        self::assertSame(EmailValidation::RESULT_UNKNOWN, $validation->result);
        self::assertNull($validation->reason);
        self::assertNull($validation->suggestion);
    }

    public function testIsImmutable(): void
    {
        $validation = new EmailValidation('ana@exemplo.com.br', 'deliverable');

        $this->expectException(\Error::class);
        /** @phpstan-ignore-next-line */
        $validation->result = 'undeliverable';
    }

    public function testCallerIdempotencyKeyIsRejected(): void
    {
        $pinga = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('validateEmail não aceita Idempotency-Key');
        $pinga->emails->validate('ana@exemplo.com.br', ['idempotency_key' => 'k1']);
    }

    public function testMalformedRequestBecomesPingaException(): void
    {
        $pinga = $this->client([self::json(422, [
            'type' => 'https://pinga.api.br/errors/validation',
            'title' => 'Dados inválidos',
            'status' => 422,
            'detail' => 'email é obrigatório',
            'errors' => ['email' => ['email é obrigatório']],
        ], ['Content-Type' => 'application/problem+json'])]);

        try {
            $pinga->emails->validate('');
            self::fail('deveria lançar PingaException');
        } catch (PingaException $e) {
            self::assertSame(422, $e->status);
            self::assertSame('https://pinga.api.br/errors/validation', $e->type);
            self::assertSame(['email' => ['email é obrigatório']], $e->errors);
        }
        self::assertCount(1, $this->history, 'escrita sem Idempotency-Key não é retentada');
    }
}
