<?php

// Atualiza a cópia vendorizada do contrato público (openapi/openapi-public.json).
//
// Fonte padrão: https://docs.pinga.api.br/openapi-public.json. Para testar contra um contrato
// ainda não publicado, passe um caminho local ou outra URL: `php scripts/sync-contract.php <fonte>`.

declare(strict_types=1);

$source = $argv[1] ?? 'https://docs.pinga.api.br/openapi-public.json';
$text = file_get_contents($source);
if ($text === false) {
    fwrite(STDERR, "Não consegui ler {$source}\n");
    exit(1);
}
$contract = json_decode($text, true);
if (!is_array($contract) || !isset($contract['openapi'], $contract['paths'])) {
    fwrite(STDERR, "{$source} não parece um documento OpenAPI\n");
    exit(1);
}
// Grava o texto como veio, sem reformatar: a cópia fica idêntica byte a byte ao artefato publicado.
file_put_contents(dirname(__DIR__) . '/openapi/openapi-public.json', $text);
echo "openapi/openapi-public.json atualizado a partir de {$source}\n";
