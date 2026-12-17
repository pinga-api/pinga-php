<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use Pinga\Operations;
use Pinga\Pinga;

/** Cada método público chama a operação certa do registro, com método, path e Idempotency-Key. */
final class ResourcesTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: \Closure(Pinga): mixed, 2: string}> */
    public static function calls(): iterable
    {
        $p = ['x' => 1];
        yield 'emails.send' => ['sendEmail', fn (Pinga $c) => $c->emails->send($p, test: true), '/v1/emails?test=true'];
        yield 'emails.validate' => ['validateEmail', fn (Pinga $c) => $c->emails->validate('ana@exemplo.com.br'), '/v1/emails/validate'];
        yield 'notifications.create' => ['createNotificationType', fn (Pinga $c) => $c->notifications->create($p), '/v1/notifications'];
        yield 'notifications.list' => ['listNotificationTypes', fn (Pinga $c) => $c->notifications->list(), '/v1/notifications'];
        yield 'notifications.get' => ['getNotificationType', fn (Pinga $c) => $c->notifications->get('s'), '/v1/notifications/s'];
        yield 'notifications.update' => ['updateNotificationType', fn (Pinga $c) => $c->notifications->update('s', $p), '/v1/notifications/s'];
        yield 'notifications.delete' => ['deleteNotificationType', fn (Pinga $c) => $c->notifications->delete('s'), '/v1/notifications/s'];
        yield 'notifications.trigger' => ['triggerNotification', fn (Pinga $c) => $c->notifications->trigger('s', $p), '/v1/notifications/s/trigger'];
        yield 'templates.create' => ['createTemplate', fn (Pinga $c) => $c->templates->create($p), '/v1/templates'];
        yield 'templates.list' => ['listTemplates', fn (Pinga $c) => $c->templates->list(), '/v1/templates'];
        yield 'templates.get' => ['getTemplate', fn (Pinga $c) => $c->templates->get('t'), '/v1/templates/t'];
        yield 'templates.getBySlug' => ['getTemplateBySlug', fn (Pinga $c) => $c->templates->getBySlug('s'), '/v1/templates/by-slug/s'];
        yield 'templates.update' => ['updateTemplate', fn (Pinga $c) => $c->templates->update('t', $p), '/v1/templates/t'];
        yield 'templates.delete' => ['deleteTemplate', fn (Pinga $c) => $c->templates->delete('t', force: true), '/v1/templates/t?force=true'];
        yield 'templates.deletionPreflight' => ['getTemplateDeletionPreflight', fn (Pinga $c) => $c->templates->deletionPreflight('t'), '/v1/templates/t/deletion-preflight'];
        yield 'templates.listVersions' => ['listTemplateVersions', fn (Pinga $c) => $c->templates->listVersions('t'), '/v1/templates/t/versions'];
        yield 'templates.publish' => ['publishTemplate', fn (Pinga $c) => $c->templates->publish('t'), '/v1/templates/t/publish'];
        yield 'templates.discardDraft' => ['discardTemplateDraft', fn (Pinga $c) => $c->templates->discardDraft('t'), '/v1/templates/t/draft'];
        yield 'templates.archive' => ['archiveTemplate', fn (Pinga $c) => $c->templates->archive('t'), '/v1/templates/t/archive'];
        yield 'templates.unarchive' => ['unarchiveTemplate', fn (Pinga $c) => $c->templates->unarchive('t'), '/v1/templates/t/unarchive'];
        yield 'templates.preview' => ['previewTemplate', fn (Pinga $c) => $c->templates->preview('t', useDraft: true), '/v1/templates/t/preview?use_draft=true'];
        yield 'templates.diffVersion' => ['diffTemplateVersion', fn (Pinga $c) => $c->templates->diffVersion('t', 2), '/v1/templates/t/versions/2/diff'];
        yield 'templates.restoreVersion' => ['restoreTemplateVersion', fn (Pinga $c) => $c->templates->restoreVersion('t', 1), '/v1/templates/t/versions/1/restore'];
        yield 'templates.export' => ['exportTemplate', fn (Pinga $c) => $c->templates->export('t'), '/v1/templates/t/export'];
        yield 'templates.exportVersion' => ['exportTemplateVersion', fn (Pinga $c) => $c->templates->exportVersion('t', 3), '/v1/templates/t/versions/3/export'];
        yield 'templates.import' => ['importTemplate', fn (Pinga $c) => $c->templates->import($p, slug: 'novo'), '/v1/templates/import?slug=novo'];
        yield 'deliveries.list' => ['listDeliveries', fn (Pinga $c) => $c->deliveries->list(), '/v1/deliveries'];
        yield 'deliveries.get' => ['getDelivery', fn (Pinga $c) => $c->deliveries->get('d'), '/v1/deliveries/d'];
        yield 'deliveries.resend' => ['resendDelivery', fn (Pinga $c) => $c->deliveries->resend('d'), '/v1/deliveries/d/resend'];
        yield 'deliveries.listWebhookAttempts' => ['listDeliveryWebhookAttempts', fn (Pinga $c) => $c->deliveries->listWebhookAttempts('d'), '/v1/deliveries/d/webhook-attempts'];
        yield 'webhooks.create' => ['createWebhook', fn (Pinga $c) => $c->webhooks->create($p), '/v1/webhooks'];
        yield 'webhooks.list' => ['listWebhooks', fn (Pinga $c) => $c->webhooks->list(), '/v1/webhooks'];
        yield 'webhooks.get' => ['getWebhook', fn (Pinga $c) => $c->webhooks->get('w'), '/v1/webhooks/w'];
        yield 'webhooks.update' => ['updateWebhook', fn (Pinga $c) => $c->webhooks->update('w', $p), '/v1/webhooks/w'];
        yield 'webhooks.delete' => ['deleteWebhook', fn (Pinga $c) => $c->webhooks->delete('w'), '/v1/webhooks/w'];
        yield 'webhooks.rotateSecret' => ['rotateWebhookSecret', fn (Pinga $c) => $c->webhooks->rotateSecret('w'), '/v1/webhooks/w/rotate-secret'];
        yield 'webhooks.test' => ['testWebhook', fn (Pinga $c) => $c->webhooks->test('w'), '/v1/webhooks/w/test'];
        yield 'webhooks.listAttempts' => ['listWebhookAttempts', fn (Pinga $c) => $c->webhooks->listAttempts('w'), '/v1/webhooks/w/attempts'];
        yield 'webhooks.reactivate' => ['reactivateWebhook', fn (Pinga $c) => $c->webhooks->reactivate('w'), '/v1/webhooks/w/reactivate'];
        yield 'webhooks.replayFailed' => ['replayFailedWebhookAttempts', fn (Pinga $c) => $c->webhooks->replayFailed('w'), '/v1/webhooks/w/replay-failed'];
        yield 'suppressions.create' => ['createSuppression', fn (Pinga $c) => $c->suppressions->create($p), '/v1/suppressions'];
        yield 'suppressions.list' => ['listSuppressions', fn (Pinga $c) => $c->suppressions->list(), '/v1/suppressions'];
        yield 'suppressions.delete' => ['deleteSuppression', fn (Pinga $c) => $c->suppressions->delete('e@x.br'), '/v1/suppressions/e%40x.br'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('calls')]
    public function testCallsRegisteredOperation(string $operationId, \Closure $call, string $expected): void
    {
        $spec = Operations::ALL[$operationId];
        $body = str_starts_with($spec['path'], '/v1/') && $spec['method'] === 'GET' && str_starts_with($operationId, 'list')
            ? ['data' => [], 'has_more' => false]
            : ['ok' => true];
        $pinga = $this->client([self::json(200, $body)]);
        $call($pinga);

        $req = $this->request(0);
        self::assertSame($spec['method'], $req->getMethod());
        $uri = $req->getUri();
        self::assertSame($expected, $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : ''));
        self::assertSame($spec['idempotent'], $req->hasHeader('Idempotency-Key'));
    }

    public function testEveryRegisteredOperationIsExercised(): void
    {
        $ids = array_map(fn (array $c) => $c[0], iterator_to_array(self::calls()));
        sort($ids);
        $all = array_keys(Operations::ALL);
        sort($all);
        self::assertSame($all, $ids);
    }
}
