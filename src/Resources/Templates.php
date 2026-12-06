<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\Page;
use Pinga\RequestOptions;

/**
 * Templates. Criar já publica a versão 1; `update` grava um rascunho e `publish` o promove à
 * próxima versão. Versões publicadas são imutáveis.
 */
final class Templates extends Resource
{
    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function create(array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('createTemplate', ['body' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function list(array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listTemplates', ['query' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function get(string $id, array $params = [], RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('getTemplate', ['path' => ['id' => $id], 'query' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function getBySlug(string $slug, array $params = [], RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('getTemplateBySlug', ['path' => ['slug' => $slug], 'query' => $params, 'options' => $options]);
    }

    /**
     * Grava um rascunho. Para valer nos envios, publique com `publish`.
     *
     * @param array<string, mixed> $params @return array<string, mixed>
     */
    public function update(string $id, array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('updateTemplate', ['path' => ['id' => $id], 'body' => $params, 'options' => $options]);
    }

    /**
     * @param array<string, mixed>|null $params
     * @param bool|null $force Apaga mesmo sem arquivar antes. Não dispensa os demais bloqueios (ver `deletionPreflight`).
     */
    public function delete(string $id, ?array $params = null, RequestOptions|array|null $options = null, ?bool $force = null): void
    {
        $this->http->request('deleteTemplate', ['path' => ['id' => $id], 'query' => ['force' => $force], 'body' => $params, 'options' => $options]);
    }

    /** O que impede a exclusão agora, antes de tentar. @return array<string, mixed> */
    public function deletionPreflight(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('getTemplateDeletionPreflight', ['path' => ['id' => $id], 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function listVersions(string $id, array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listTemplateVersions', ['path' => ['id' => $id], 'query' => $params, 'options' => $options]);
    }

    /**
     * Promove o rascunho à próxima versão publicada.
     *
     * @param array<string, mixed>|null $params @return array<string, mixed>
     */
    public function publish(string $id, ?array $params = null, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('publishTemplate', ['path' => ['id' => $id], 'body' => $params, 'options' => $options]);
    }

    public function discardDraft(string $id, RequestOptions|array|null $options = null): void
    {
        $this->http->request('discardTemplateDraft', ['path' => ['id' => $id], 'options' => $options]);
    }

    /** @param array<string, mixed>|null $params @return array<string, mixed> */
    public function archive(string $id, ?array $params = null, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('archiveTemplate', ['path' => ['id' => $id], 'body' => $params, 'options' => $options]);
    }

    /** @return array<string, mixed> */
    public function unarchive(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('unarchiveTemplate', ['path' => ['id' => $id], 'options' => $options]);
    }

    /**
     * @param array<string, mixed> $params
     * @param int|null $version Versão publicada a renderizar. Padrão: a ativa.
     * @param bool|null $useDraft Renderiza o rascunho em vez de uma versão publicada.
     * @return array<string, mixed>
     */
    public function preview(string $id, array $params = [], RequestOptions|array|null $options = null, ?int $version = null, ?bool $useDraft = null): array
    {
        return (array) $this->http->request('previewTemplate', [
            'path' => ['id' => $id],
            'query' => ['version' => $version, 'use_draft' => $useDraft],
            'body' => (object) $params,
            'options' => $options,
        ]);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function diffVersion(string $id, int $version, array $params = [], RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('diffTemplateVersion', ['path' => ['id' => $id, 'n' => $version], 'query' => $params, 'options' => $options]);
    }

    /**
     * Publica uma cópia de uma versão antiga como a próxima versão.
     *
     * @param array<string, mixed>|null $params @return array<string, mixed>
     */
    public function restoreVersion(string $id, int $version, ?array $params = null, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('restoreTemplateVersion', ['path' => ['id' => $id, 'n' => $version], 'body' => $params, 'options' => $options]);
    }

    /**
     * Exporta a versão ativa num envelope que `import` aceita de volta.
     *
     * @param array<string, mixed> $params @return array<string, mixed>
     */
    public function export(string $id, array $params = [], RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('exportTemplate', ['path' => ['id' => $id], 'query' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function exportVersion(string $id, int $version, array $params = [], RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('exportTemplateVersion', ['path' => ['id' => $id, 'n' => $version], 'query' => $params, 'options' => $options]);
    }

    /**
     * @param array<string, mixed> $envelope Envelope devolvido por `export`.
     * @param string|null $slug Importa sob outro slug.
     * @param string|null $name Importa sob outro nome.
     * @return array<string, mixed>
     */
    public function import(array $envelope, RequestOptions|array|null $options = null, ?string $slug = null, ?string $name = null): array
    {
        return (array) $this->http->request('importTemplate', ['query' => ['slug' => $slug, 'name' => $name], 'body' => $envelope, 'options' => $options]);
    }
}
