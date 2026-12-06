<?php

// Gate de cobertura SDK × contrato. Ver scripts/Coverage.php para as regras.
//
//   php scripts/check-coverage.php                          # contra openapi/openapi-public.json
//   php scripts/check-coverage.php --contract <caminho|url>

declare(strict_types=1);

use Pinga\Operations;
use Pinga\Scripts\Coverage;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
$flag = array_search('--contract', $argv, true);
$source = $flag !== false ? ($argv[$flag + 1] ?? null) : $root . '/openapi/openapi-public.json';
if ($source === null) {
    fwrite(STDERR, "--contract exige um caminho ou URL\n");
    exit(2);
}

$text = file_get_contents($source);
if ($text === false) {
    fwrite(STDERR, "Não consegui ler {$source}\n");
    exit(2);
}
$contract = Coverage::readContract(json_decode($text, true, 512, JSON_THROW_ON_ERROR));
$config = json_decode((string) file_get_contents($root . '/sdk-coverage.json'), true, 512, JSON_THROW_ON_ERROR);

$sources = array_map('file_get_contents', glob($root . '/src/Resources/*.php') ?: []);
$report = Coverage::check($contract, Operations::ALL, Coverage::findUsedOperations($sources), $config);

echo "Contrato: {$source}\n";
printf(
    "Escopo (%s): %d/%d operações cobertas, %d excluídas.\n",
    implode(', ', $config['scope']['tags']),
    $report['covered'],
    $report['inScope'],
    $report['excluded'],
);
if ($report['outOfScopeCovered'] !== []) {
    echo 'Fora do escopo, também cobertas: ' . implode(', ', $report['outOfScopeCovered']) . "\n";
}
if ($report['failures'] !== []) {
    fwrite(STDERR, sprintf("\n%d falha(s):\n", count($report['failures'])));
    foreach ($report['failures'] as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}
echo "Gate de cobertura verde.\n";
