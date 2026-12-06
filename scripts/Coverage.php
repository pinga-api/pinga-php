<?php

declare(strict_types=1);

namespace Pinga\Scripts;

/**
 * Lógica do gate de cobertura SDK × contrato, separada da CLI (scripts/check-coverage.php) para
 * poder ser testada. Mesmo desenho do SDK TypeScript (pinga-node, scripts/coverage.ts):
 *
 *   1. o SDK declara, num registro (src/Operations.php), cada operationId que cobre, com método,
 *      path e se manda Idempotency-Key;
 *   2. o gate lê o contrato publicado (openapi-public.json) e um arquivo de escopo
 *      (sdk-coverage.json: tags obrigatórias + exclusões justificadas);
 *   3. falha quando uma operação do escopo não tem método, quando um método aponta para uma
 *      operação que não existe mais (ou mudou de método, path ou idempotência), quando uma
 *      entrada do registro não é usada por nenhum método, e quando uma exclusão está vencida.
 */
final class Coverage
{
    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * @param array<string, mixed> $document
     * @return array<string, array{operationId: string, method: string, path: string, tag: ?string, idempotent: bool}>
     */
    public static function readContract(array $document): array
    {
        $operations = [];
        foreach ($document['paths'] ?? [] as $path => $item) {
            foreach (self::METHODS as $method) {
                $operation = $item[$method] ?? null;
                if (!is_array($operation) || !isset($operation['operationId'])) {
                    continue;
                }
                $idempotent = false;
                foreach ($operation['parameters'] ?? [] as $p) {
                    if (($p['in'] ?? null) === 'header' && strtolower((string) ($p['name'] ?? '')) === 'idempotency-key') {
                        $idempotent = true;
                    }
                }
                $operations[$operation['operationId']] = [
                    'operationId' => $operation['operationId'],
                    'method' => strtoupper($method),
                    'path' => (string) $path,
                    'tag' => $operation['tags'][0] ?? null,
                    'idempotent' => $idempotent,
                ];
            }
        }
        return $operations;
    }

    /**
     * @param array<string, array{operationId: string, method: string, path: string, tag: ?string, idempotent: bool}> $contract
     * @param array<string, array{method: string, path: string, idempotent: bool}> $registry
     * @param array<string, true> $used
     * @param array{scope: array{tags: list<string>}, exclusions: list<array{operationId: string, reason?: string}>} $config
     * @return array{failures: list<string>, inScope: int, covered: int, excluded: int, outOfScopeCovered: list<string>}
     */
    public static function check(array $contract, array $registry, array $used, array $config): array
    {
        $failures = [];
        $scope = array_fill_keys($config['scope']['tags'], true);
        $excluded = [];
        foreach ($config['exclusions'] as $e) {
            $excluded[$e['operationId']] = $e['reason'] ?? '';
        }

        foreach (array_keys($scope) as $tag) {
            $found = false;
            foreach ($contract as $op) {
                $found = $found || $op['tag'] === $tag;
            }
            if (!$found) {
                $failures[] = "Tag de escopo \"{$tag}\" não existe no contrato.";
            }
        }

        foreach ($registry as $id => $entry) {
            $op = $contract[$id] ?? null;
            if ($op === null) {
                $failures[] = "{$id}: o SDK tem método para uma operação que não existe mais no contrato.";
                continue;
            }
            if ($op['method'] !== $entry['method'] || $op['path'] !== $entry['path']) {
                $failures[] = "{$id}: o SDK chama {$entry['method']} {$entry['path']}, o contrato diz {$op['method']} {$op['path']}.";
            }
            if ($op['idempotent'] !== $entry['idempotent']) {
                $failures[] = sprintf(
                    '%s: o SDK %s Idempotency-Key, o contrato %s o header.',
                    $id,
                    $entry['idempotent'] ? 'manda' : 'não manda',
                    $op['idempotent'] ? 'declara' : 'não declara',
                );
            }
            if (!isset($used[$id])) {
                $failures[] = "{$id}: está no registro, mas nenhum método do SDK a chama.";
            }
        }

        foreach (array_keys($used) as $id) {
            if (!isset($registry[$id])) {
                $failures[] = "{$id}: um método chama uma operação que não está no registro.";
            }
        }

        foreach ($excluded as $id => $reason) {
            if (trim($reason) === '') {
                $failures[] = "{$id}: exclusão sem motivo.";
            }
            $op = $contract[$id] ?? null;
            if ($op === null) {
                $failures[] = "{$id}: exclusão de uma operação que não existe mais no contrato. Remova a entrada.";
            } elseif (!isset($scope[$op['tag'] ?? ''])) {
                $failures[] = "{$id}: exclusão de uma operação fora do escopo. Remova a entrada.";
            }
            if (isset($registry[$id])) {
                $failures[] = "{$id}: excluída, mas o SDK já a cobre. Remova a exclusão.";
            }
        }

        $inScope = 0;
        $covered = 0;
        foreach ($contract as $op) {
            if (!isset($scope[$op['tag'] ?? ''])) {
                continue;
            }
            $inScope++;
            if (isset($registry[$op['operationId']])) {
                $covered++;
            } elseif (!isset($excluded[$op['operationId']])) {
                $failures[] = "{$op['operationId']} ({$op['method']} {$op['path']}, {$op['tag']}): operação do escopo sem método no SDK.";
            }
        }

        $outOfScopeCovered = [];
        foreach (array_keys($registry) as $id) {
            $tag = $contract[$id]['tag'] ?? null;
            if ($tag !== null && !isset($scope[$tag])) {
                $outOfScopeCovered[] = $id;
            }
        }

        return [
            'failures' => $failures,
            'inScope' => $inScope,
            'covered' => $covered,
            'excluded' => count($excluded),
            'outOfScopeCovered' => $outOfScopeCovered,
        ];
    }

    /**
     * operationIds que os métodos de recurso passam a `request(...)` ou `paginate(...)`.
     *
     * @param list<string> $sources
     * @return array<string, true>
     */
    public static function findUsedOperations(array $sources): array
    {
        $used = [];
        foreach ($sources as $source) {
            preg_match_all('/->(?:request|paginate)\(\s*[\'"](\w+)[\'"]/', $source, $m);
            foreach ($m[1] as $id) {
                $used[$id] = true;
            }
        }
        return $used;
    }
}
