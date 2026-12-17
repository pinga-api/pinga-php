<?php

declare(strict_types=1);

namespace Pinga;

/**
 * Registro das operações do contrato que o SDK cobre, pelo `operationId` do openapi-public.json.
 *
 * Todo método de recurso chama `request('<operationId>', ...)` ou `paginate('<operationId>', ...)`
 * com uma chave daqui. O gate de cobertura (scripts/check-coverage.php) confere método, path e
 * `Idempotency-Key` de cada entrada contra o contrato, e confere que cada entrada é usada.
 *
 * `idempotent`: a operação aceita `Idempotency-Key`. O SDK manda a chave (a do chamador, ou uma
 * gerada) e, por isso, pode retentar a escrita com segurança.
 */
final class Operations
{
    /** @var array<string, array{method: string, path: string, idempotent: bool}> */
    public const ALL = [
        // Envio
        'sendEmail' => ['method' => 'POST', 'path' => '/v1/emails', 'idempotent' => true],
        'validateEmail' => ['method' => 'POST', 'path' => '/v1/emails/validate', 'idempotent' => false],

        // Tipos de notificação
        'createNotificationType' => ['method' => 'POST', 'path' => '/v1/notifications', 'idempotent' => true],
        'listNotificationTypes' => ['method' => 'GET', 'path' => '/v1/notifications', 'idempotent' => false],
        'getNotificationType' => ['method' => 'GET', 'path' => '/v1/notifications/{slug}', 'idempotent' => false],
        'updateNotificationType' => ['method' => 'PUT', 'path' => '/v1/notifications/{slug}', 'idempotent' => true],
        'deleteNotificationType' => ['method' => 'DELETE', 'path' => '/v1/notifications/{slug}', 'idempotent' => false],
        'triggerNotification' => ['method' => 'POST', 'path' => '/v1/notifications/{slug}/trigger', 'idempotent' => true],

        // Templates
        'createTemplate' => ['method' => 'POST', 'path' => '/v1/templates', 'idempotent' => true],
        'listTemplates' => ['method' => 'GET', 'path' => '/v1/templates', 'idempotent' => false],
        'getTemplate' => ['method' => 'GET', 'path' => '/v1/templates/{id}', 'idempotent' => false],
        'updateTemplate' => ['method' => 'PUT', 'path' => '/v1/templates/{id}', 'idempotent' => true],
        'deleteTemplate' => ['method' => 'DELETE', 'path' => '/v1/templates/{id}', 'idempotent' => false],
        'getTemplateBySlug' => ['method' => 'GET', 'path' => '/v1/templates/by-slug/{slug}', 'idempotent' => false],
        'listTemplateVersions' => ['method' => 'GET', 'path' => '/v1/templates/{id}/versions', 'idempotent' => false],
        'publishTemplate' => ['method' => 'POST', 'path' => '/v1/templates/{id}/publish', 'idempotent' => true],
        'discardTemplateDraft' => ['method' => 'DELETE', 'path' => '/v1/templates/{id}/draft', 'idempotent' => false],
        'archiveTemplate' => ['method' => 'POST', 'path' => '/v1/templates/{id}/archive', 'idempotent' => false],
        'unarchiveTemplate' => ['method' => 'POST', 'path' => '/v1/templates/{id}/unarchive', 'idempotent' => false],
        'getTemplateDeletionPreflight' => ['method' => 'GET', 'path' => '/v1/templates/{id}/deletion-preflight', 'idempotent' => false],
        'previewTemplate' => ['method' => 'POST', 'path' => '/v1/templates/{id}/preview', 'idempotent' => false],
        'diffTemplateVersion' => ['method' => 'GET', 'path' => '/v1/templates/{id}/versions/{n}/diff', 'idempotent' => false],
        'restoreTemplateVersion' => ['method' => 'POST', 'path' => '/v1/templates/{id}/versions/{n}/restore', 'idempotent' => true],
        'exportTemplate' => ['method' => 'GET', 'path' => '/v1/templates/{id}/export', 'idempotent' => false],
        'exportTemplateVersion' => ['method' => 'GET', 'path' => '/v1/templates/{id}/versions/{n}/export', 'idempotent' => false],
        'importTemplate' => ['method' => 'POST', 'path' => '/v1/templates/import', 'idempotent' => true],

        // Entregas
        'listDeliveries' => ['method' => 'GET', 'path' => '/v1/deliveries', 'idempotent' => false],
        'getDelivery' => ['method' => 'GET', 'path' => '/v1/deliveries/{id}', 'idempotent' => false],
        'resendDelivery' => ['method' => 'POST', 'path' => '/v1/deliveries/{id}/resend', 'idempotent' => true],
        'listDeliveryWebhookAttempts' => ['method' => 'GET', 'path' => '/v1/deliveries/{id}/webhook-attempts', 'idempotent' => false],

        // Webhooks
        'createWebhook' => ['method' => 'POST', 'path' => '/v1/webhooks', 'idempotent' => false],
        'listWebhooks' => ['method' => 'GET', 'path' => '/v1/webhooks', 'idempotent' => false],
        'getWebhook' => ['method' => 'GET', 'path' => '/v1/webhooks/{id}', 'idempotent' => false],
        'updateWebhook' => ['method' => 'PUT', 'path' => '/v1/webhooks/{id}', 'idempotent' => false],
        'deleteWebhook' => ['method' => 'DELETE', 'path' => '/v1/webhooks/{id}', 'idempotent' => false],
        'rotateWebhookSecret' => ['method' => 'POST', 'path' => '/v1/webhooks/{id}/rotate-secret', 'idempotent' => false],
        'testWebhook' => ['method' => 'POST', 'path' => '/v1/webhooks/{id}/test', 'idempotent' => false],
        'listWebhookAttempts' => ['method' => 'GET', 'path' => '/v1/webhooks/{id}/attempts', 'idempotent' => false],
        'reactivateWebhook' => ['method' => 'POST', 'path' => '/v1/webhooks/{id}/reactivate', 'idempotent' => false],
        'replayFailedWebhookAttempts' => ['method' => 'POST', 'path' => '/v1/webhooks/{id}/replay-failed', 'idempotent' => false],

        // Supressões
        'createSuppression' => ['method' => 'POST', 'path' => '/v1/suppressions', 'idempotent' => false],
        'listSuppressions' => ['method' => 'GET', 'path' => '/v1/suppressions', 'idempotent' => false],
        'deleteSuppression' => ['method' => 'DELETE', 'path' => '/v1/suppressions/{email}', 'idempotent' => false],
    ];
}
