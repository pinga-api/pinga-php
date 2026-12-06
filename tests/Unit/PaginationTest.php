<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

final class PaginationTest extends TestCase
{
    public function testIteratesAllPagesByCursor(): void
    {
        $pinga = $this->client([
            self::json(200, ['data' => [['id' => 'a'], ['id' => 'b']], 'has_more' => true, 'next_cursor' => 'opaco==1']),
            self::json(200, ['data' => [['id' => 'c']], 'has_more' => true, 'next_cursor' => 'opaco==2']),
            self::json(200, ['data' => [['id' => 'd']], 'has_more' => false, 'next_cursor' => null]),
        ]);
        $ids = [];
        foreach ($pinga->deliveries->list(['status' => 'bounced', 'limit' => 2]) as $delivery) {
            $ids[] = $delivery['id'];
        }
        self::assertSame(['a', 'b', 'c', 'd'], $ids);
        self::assertSame('status=bounced&limit=2', $this->request(0)->getUri()->getQuery());
        self::assertSame('status=bounced&limit=2&cursor=opaco%3D%3D1', $this->request(1)->getUri()->getQuery());
        self::assertSame('status=bounced&limit=2&cursor=opaco%3D%3D2', $this->request(2)->getUri()->getQuery());
    }

    public function testIteratorToArrayKeepsAllItems(): void
    {
        $pinga = $this->client([
            self::json(200, ['data' => [['id' => 'a']], 'has_more' => true, 'next_cursor' => 'c1']),
            self::json(200, ['data' => [['id' => 'b']], 'has_more' => false]),
        ]);
        self::assertCount(2, iterator_to_array($pinga->templates->list(), false));
    }

    public function testManualPaging(): void
    {
        $pinga = $this->client([
            self::json(200, ['data' => [['id' => 'a']], 'has_more' => true, 'next_cursor' => 'c1']),
            self::json(200, ['data' => [['id' => 'b']], 'has_more' => false]),
        ]);
        $page = $pinga->templates->list(['limit' => 1]);
        self::assertSame([['id' => 'a']], $page->data);
        self::assertTrue($page->hasNextPage());
        $page = $page->nextPage();
        self::assertSame('b', $page->data[0]['id']);
        self::assertFalse($page->hasNextPage());
        $this->expectException(\LogicException::class);
        $page->nextPage();
    }

    public function testStopsWhenHasMoreWithoutCursor(): void
    {
        $pinga = $this->client([self::json(200, ['data' => [['id' => 'a']], 'has_more' => true, 'next_cursor' => null])]);
        self::assertCount(1, iterator_to_array($pinga->webhooks->list(), false));
        self::assertCount(1, $this->history);
    }

    public function testStartsFromGivenCursor(): void
    {
        $pinga = $this->client([self::json(200, ['data' => [], 'has_more' => false])]);
        $pinga->suppressions->list(['cursor' => 'guardado']);
        self::assertSame('cursor=guardado', $this->request(0)->getUri()->getQuery());
    }

    public function testPathParamsKeptOnNextPages(): void
    {
        $pinga = $this->client([
            self::json(200, ['data' => [['n' => 1]], 'has_more' => true, 'next_cursor' => 'c']),
            self::json(200, ['data' => [['n' => 2]], 'has_more' => false]),
        ]);
        iterator_to_array($pinga->templates->listVersions('tpl_1', ['limit' => 1]), false);
        self::assertSame('/v1/templates/tpl_1/versions', $this->request(1)->getUri()->getPath());
        self::assertSame('limit=1&cursor=c', $this->request(1)->getUri()->getQuery());
    }
}
