<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use Pinga\Operations;
use Pinga\Scripts\Coverage;

final class CoverageTest extends \PHPUnit\Framework\TestCase
{
    /** @return array<string, mixed> */
    private static function contract(): array
    {
        return ['paths' => [
            '/v1/emails' => ['post' => [
                'operationId' => 'sendEmail',
                'tags' => ['Envio'],
                'parameters' => [['name' => 'Idempotency-Key', 'in' => 'header']],
            ]],
            '/v1/suppressions' => [
                'get' => ['operationId' => 'listSuppressions', 'tags' => ['Supressões']],
            ],
            '/v1/campaigns' => ['get' => ['operationId' => 'listCampaigns', 'tags' => ['Campanhas']]],
        ]];
    }

    private const CONFIG = ['scope' => ['tags' => ['Envio', 'Supressões']], 'exclusions' => []];

    public function testGreenWhenEverythingMatches(): void
    {
        $registry = [
            'sendEmail' => ['method' => 'POST', 'path' => '/v1/emails', 'idempotent' => true],
            'listSuppressions' => ['method' => 'GET', 'path' => '/v1/suppressions', 'idempotent' => false],
        ];
        $report = Coverage::check(Coverage::readContract(self::contract()), $registry, ['sendEmail' => true, 'listSuppressions' => true], self::CONFIG);
        self::assertSame([], $report['failures']);
        self::assertSame(2, $report['inScope']);
        self::assertSame(2, $report['covered']);
    }

    public function testFailsOnMissingDriftUnusedAndStaleExclusion(): void
    {
        $registry = [
            'sendEmail' => ['method' => 'POST', 'path' => '/v1/email', 'idempotent' => false],
            'removida' => ['method' => 'GET', 'path' => '/v1/x', 'idempotent' => false],
        ];
        $config = ['scope' => ['tags' => ['Envio', 'Supressões', 'Inexistente']], 'exclusions' => [
            ['operationId' => 'listCampaigns', 'reason' => 'fora'],
            ['operationId' => 'sumiu', 'reason' => ''],
        ]];
        $failures = implode("\n", Coverage::check(Coverage::readContract(self::contract()), $registry, ['naoRegistrada' => true], $config)['failures']);

        self::assertStringContainsString('Tag de escopo "Inexistente"', $failures);
        self::assertStringContainsString('sendEmail: o SDK chama POST /v1/email', $failures);
        self::assertStringContainsString('sendEmail: o SDK não manda Idempotency-Key', $failures);
        self::assertStringContainsString('sendEmail: está no registro, mas nenhum método', $failures);
        self::assertStringContainsString('removida: o SDK tem método para uma operação que não existe', $failures);
        self::assertStringContainsString('naoRegistrada: um método chama uma operação que não está no registro', $failures);
        self::assertStringContainsString('listCampaigns: exclusão de uma operação fora do escopo', $failures);
        self::assertStringContainsString('sumiu: exclusão sem motivo', $failures);
        self::assertStringContainsString('listSuppressions (GET /v1/suppressions, Supressões): operação do escopo sem método', $failures);
    }

    public function testFindsOperationsUsedByResources(): void
    {
        $used = Coverage::findUsedOperations([
            "\$this->http->request('getDelivery', []);\n\$this->http->paginate(\n 'listDeliveries', []);",
        ]);
        self::assertSame(['getDelivery' => true, 'listDeliveries' => true], $used);
    }

    public function testRealRegistryAgainstVendoredContractIsGreen(): void
    {
        $root = dirname(__DIR__, 2);
        $contract = Coverage::readContract(json_decode((string) file_get_contents("{$root}/openapi/openapi-public.json"), true));
        $config = json_decode((string) file_get_contents("{$root}/sdk-coverage.json"), true);
        $sources = array_map('file_get_contents', glob("{$root}/src/Resources/*.php") ?: []);
        $report = Coverage::check($contract, Operations::ALL, Coverage::findUsedOperations($sources), $config);

        self::assertSame([], $report['failures']);
        self::assertCount(42, Operations::ALL);
        self::assertSame(42, $report['covered']);
    }
}
