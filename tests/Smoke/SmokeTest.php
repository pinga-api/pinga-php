<?php

declare(strict_types=1);

namespace Pinga\Tests\Smoke;

use GuzzleHttp\Client;
use Pinga\Exception\PingaException;
use Pinga\Pinga;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/**
 * Smoke de integração: o SDK de verdade contra uma API de verdade.
 *
 * Parametrizado por base URL. Sem PINGA_SMOKE_BASE_URL, a suíte é pulada.
 *
 * Contra a stack de E2E local do monorepo (`e2e/`, API em http://localhost:8080):
 *
 *   PINGA_SMOKE_BASE_URL=http://localhost:8080 PINGA_SMOKE_PROVISION=1 composer smoke
 *
 * `PINGA_SMOKE_PROVISION=1` cria um tenant isolado pela fixture `/internal/test/organizations`,
 * que só existe na stack de E2E — e o smoke recusa provisionar fora de loopback. Contra qualquer
 * outro ambiente, passe a chave e o remetente:
 *
 *   PINGA_SMOKE_BASE_URL=... PINGA_API_KEY=pg_test_... PINGA_SMOKE_FROM=no-reply@seu-dominio \
 *   PINGA_SMOKE_TO=sink@seu-dominio composer smoke
 *
 * O smoke manda emails de verdade (um envio, um reenvio idempotente e um disparo de tipo de
 * notificação). Fora da stack local, use um destinatário que você controla.
 */
final class SmokeTest extends TestCase
{
    private static ?Pinga $pinga = null;
    /** @var array{apiKey: string, from: string, to: string} */
    private static array $tenant;
    private static string $runId;
    private static string $baseUrl;

    public static function setUpBeforeClass(): void
    {
        $baseUrl = getenv('PINGA_SMOKE_BASE_URL');
        if ($baseUrl === false || $baseUrl === '') {
            return;
        }
        self::$baseUrl = rtrim($baseUrl, '/');
        self::$runId = base_convert((string) time(), 10, 36) . bin2hex(random_bytes(2));
        if (getenv('PINGA_SMOKE_PROVISION') === '1') {
            self::$tenant = self::provision(self::$baseUrl);
        } else {
            $apiKey = getenv('PINGA_API_KEY');
            $from = getenv('PINGA_SMOKE_FROM');
            $to = getenv('PINGA_SMOKE_TO');
            if (!$apiKey || !$from || !$to) {
                throw new \RuntimeException('Sem PINGA_SMOKE_PROVISION=1, defina PINGA_API_KEY, PINGA_SMOKE_FROM e PINGA_SMOKE_TO.');
            }
            self::$tenant = ['apiKey' => $apiKey, 'from' => $from, 'to' => $to];
        }
        self::$pinga = new Pinga(['api_key' => self::$tenant['apiKey'], 'base_url' => self::$baseUrl]);
    }

    protected function setUp(): void
    {
        if (self::$pinga === null) {
            self::markTestSkipped('PINGA_SMOKE_BASE_URL não definido.');
        }
    }

    /** @return array{apiKey: string, from: string, to: string} */
    private static function provision(string $url): array
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            throw new \RuntimeException("PINGA_SMOKE_PROVISION só roda contra loopback, não contra {$host}");
        }
        $runId = self::$runId;
        $response = (new Client(['http_errors' => false]))->post("{$url}/internal/test/organizations", [
            'json' => ['name' => "SDK PHP smoke {$runId}", 'slug' => "sdk-php-smoke-{$runId}", 'plan' => 'growth'],
        ]);
        if ($response->getStatusCode() !== 201) {
            throw new \RuntimeException('Provisionamento falhou: ' . $response->getStatusCode());
        }
        $body = json_decode((string) $response->getBody(), true);
        return [
            'apiKey' => $body['api_key']['plaintext'],
            'from' => $body['org']['default_sender_email'],
            'to' => "sdk-php-smoke-{$runId}@example.com",
        ];
    }

    private function slug(): string
    {
        return 'sdk_php_smoke_' . self::$runId;
    }

    public function testCreatesAndPublishesTemplate(): string
    {
        $pinga = self::$pinga;
        $created = $pinga->templates->create([
            'slug' => $this->slug(),
            'name' => 'SDK PHP smoke ' . self::$runId,
            'from_address' => self::$tenant['from'],
            'subject' => 'Oi {{ nome }}',
            'body' => '<p>Oi {{ nome }}, este é o smoke do SDK PHP.</p>',
        ]);
        $id = $created['id'];

        $pinga->templates->update($id, ['subject' => 'Olá {{ nome }}']);
        $published = $pinga->templates->publish($id, ['change_summary' => 'smoke']);
        self::assertSame($id, $published['id']);
        self::assertSame($id, $pinga->templates->getBySlug($this->slug())['id']);

        $versions = [];
        foreach ($pinga->templates->listVersions($id, ['limit' => 1]) as $version) {
            $versions[] = $version['version'];
        }
        sort($versions);
        self::assertSame([1, 2], $versions);
        return $id;
    }

    #[Depends('testCreatesAndPublishesTemplate')]
    public function testSendsWithIdempotencyAndTracksDelivery(): void
    {
        $pinga = self::$pinga;
        $params = [
            'template' => ['slug' => $this->slug()],
            'recipient' => ['email' => self::$tenant['to'], 'name' => 'Smoke'],
            'variables' => ['nome' => 'Smoke'],
            'category' => 'transactional',
        ];
        $key = 'sdk-php-smoke-' . self::$runId;
        $first = $pinga->emails->send($params, ['idempotency_key' => $key]);
        $replay = $pinga->emails->send($params, ['idempotency_key' => $key]);
        self::assertSame($first['delivery_id'], $replay['delivery_id']);

        $deadline = time() + 30;
        do {
            $delivery = $pinga->deliveries->get($first['delivery_id']);
            if (!in_array($delivery['status'], ['queued', 'sending'], true)) {
                break;
            }
            usleep(500_000);
        } while (time() < $deadline);
        self::assertContains($delivery['status'], ['sent', 'delivered']);

        $page = $pinga->deliveries->list(['recipient_email' => self::$tenant['to'], 'limit' => 10]);
        self::assertContains($first['delivery_id'], array_column($page->data, 'id'));
    }

    #[Depends('testCreatesAndPublishesTemplate')]
    public function testTriggersNotificationType(string $templateId): void
    {
        $pinga = self::$pinga;
        $typeSlug = 'sdk-php-smoke-' . self::$runId;
        $pinga->notifications->create([
            'slug' => $typeSlug,
            'name' => 'SDK PHP smoke',
            'is_active' => true,
            'channels' => [['channel' => 'email', 'template_id' => $templateId]],
        ]);
        $triggered = $pinga->notifications->trigger($typeSlug, ['recipient' => ['email' => self::$tenant['to']], 'variables' => ['nome' => 'Smoke']]);
        self::assertNotEmpty($triggered);

        $slugs = [];
        foreach ($pinga->notifications->list() as $type) {
            $slugs[] = $type['slug'];
        }
        self::assertContains($typeSlug, $slugs);
    }

    public function testManagesSuppressions(): void
    {
        $pinga = self::$pinga;
        $email = 'suprimido-' . self::$runId . '@example.com';
        $pinga->suppressions->create(['email' => $email, 'reason' => 'manual']);
        $page = $pinga->suppressions->list(['search' => $email]);
        self::assertContains($email, array_column($page->data, 'email'));
        $pinga->suppressions->delete($email);
    }

    public function testManagesWebhooks(): void
    {
        $pinga = self::$pinga;
        $created = $pinga->webhooks->create(['url' => 'https://example.com/sdk-php-smoke/' . self::$runId, 'events' => ['email.delivered']]);
        self::assertStringStartsWith('whsec_', $created['secret']);
        $fetched = $pinga->webhooks->get($created['webhook']['id']);
        self::assertSame($created['webhook']['id'], $fetched['webhook']['id']);
        $pinga->webhooks->delete($created['webhook']['id']);
    }

    public function testProblemDetailsBecomePingaException(): void
    {
        try {
            self::$pinga->templates->get('00000000-0000-7000-8000-000000000000');
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(404, $e->status);
            self::assertMatchesRegularExpression('#^https://pinga\.api\.br/errors/#', $e->type);
            self::assertNotEmpty($e->traceId);
        }
    }

    public function testInvalidKeyIs401WithoutLeakingKey(): void
    {
        $anonymous = new Pinga(['api_key' => 'pg_test_invalidinvalidinvalidinvalid00', 'base_url' => self::$baseUrl]);
        try {
            $anonymous->deliveries->list();
            self::fail('esperava PingaException');
        } catch (PingaException $e) {
            self::assertSame(401, $e->status);
            self::assertStringNotContainsString('pg_test_invalid', $e->getMessage());
        }
    }
}
