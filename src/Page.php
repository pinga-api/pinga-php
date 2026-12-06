<?php

declare(strict_types=1);

namespace Pinga;

/**
 * Uma página de uma listagem, com acesso à próxima. Iterar a página (`foreach`) percorre os itens
 * desta e das seguintes, buscando as páginas sob demanda por `next_cursor`. O cursor é opaco.
 *
 * ```php
 * $page = $pinga->deliveries->list(['limit' => 50]);
 * $page->data;                         // itens só desta página
 * foreach ($pinga->deliveries->list(['status' => 'bounced']) as $delivery) { ... } // todos
 * ```
 *
 * @implements \IteratorAggregate<int, array<string, mixed>>
 */
final class Page implements \IteratorAggregate
{
    /** @var list<array<string, mixed>> */
    public readonly array $data;
    public readonly bool $hasMore;
    public readonly ?string $nextCursor;
    /** @var \Closure(?string): array<string, mixed> */
    private readonly \Closure $fetchPage;

    /** @param array<string, mixed> $response @param \Closure(?string): array<string, mixed> $fetchPage */
    public function __construct(array $response, \Closure $fetchPage)
    {
        $this->data = array_values(is_array($response['data'] ?? null) ? $response['data'] : []);
        $this->hasMore = ($response['has_more'] ?? false) === true;
        $cursor = $response['next_cursor'] ?? null;
        $this->nextCursor = is_string($cursor) && $cursor !== '' ? $cursor : null;
        $this->fetchPage = $fetchPage;
    }

    /** Há próxima página. Exige `has_more` e um cursor: sem cursor, a iteração para em vez de repetir a página. */
    public function hasNextPage(): bool
    {
        return $this->hasMore && $this->nextCursor !== null;
    }

    public function nextPage(): self
    {
        if (!$this->hasNextPage()) {
            throw new \LogicException('Não há próxima página: confira hasNextPage() antes.');
        }
        return new self(($this->fetchPage)($this->nextCursor), $this->fetchPage);
    }

    /** @return \Generator<array<string, mixed>> */
    public function getIterator(): \Generator
    {
        $page = $this;
        while (true) {
            foreach ($page->data as $item) {
                yield $item;
            }
            if (!$page->hasNextPage()) {
                return;
            }
            $page = $page->nextPage();
        }
    }
}
