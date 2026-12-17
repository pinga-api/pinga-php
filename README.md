# pinga-php

SDK PHP oficial da [Pinga](https://pinga.api.br), API de email transacional.

- **PHP 8.2+**, sobre o Guzzle 7 (o mesmo que o Laravel já traz).
- Idempotência, retentativa, paginação, erros tipados e verificação de webhook já resolvidos, com
  o mesmo comportamento do [SDK TypeScript](https://github.com/pinga-api/pinga-node).
- Cobre o núcleo transacional do [contrato público](https://docs.pinga.api.br/openapi-public.json):
  envio, tipos de notificação, templates, entregas, webhooks e supressões (43 operações).

Usa Laravel? O pacote [`pinga-api/pinga-laravel`](https://github.com/pinga-api/pinga-laravel) traz
o service provider, a facade e um transporte de email: você troca `MAIL_MAILER` e continua usando
`Mail::send` e Mailables.

> Versão `0.x`: a superfície pode mudar entre versões menores até o contrato da API estabilizar.

## Instalação

```bash
composer require pinga-api/pinga-php
```

## Primeiro envio

Você precisa de uma API key (painel → **Configurações → API keys**), de um domínio remetente
verificado e de um template publicado. O [início rápido](https://docs.pinga.api.br/inicio-rapido)
cobre os três passos.

```bash
export PINGA_API_KEY="pg_live_..."
```

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$pinga = new Pinga\Pinga(); // lê PINGA_API_KEY do ambiente

$resposta = $pinga->emails->send(
    [
        'template' => ['slug' => 'resgate_de_brinde'],
        'recipient' => ['email' => 'ana@exemplo.com.br', 'name' => 'Ana'],
        'variables' => ['nome' => 'Ana', 'brinde' => 'camiseta tamanho M'],
        'category' => 'transactional',
    ],
    ['idempotency_key' => "pedido-{$pedidoId}"],
);

echo $resposta['delivery_id'];
```

O envio é assíncrono: a resposta (`202`) diz que a Pinga aceitou o trabalho, não que o email chegou.

Envio com HTML direto, sem template:

```php
$pinga->emails->send([
    'from' => ['address' => 'no-reply@suaempresa.com.br', 'name' => 'Sua Empresa'],
    'to' => ['address' => 'ana@exemplo.com.br'],
    'subject' => 'Seu recibo',
    'html' => '<p>Obrigado pela compra.</p>',
    'category' => 'transactional',
]);
```

## Validar email no cadastro

`emails->validate()` confere um endereço com as mesmas regras que o envio aplica (sintaxe, erro de
digitação provável no domínio, domínio sem MX) sem enviar nada nem gravar nada. Use no formulário
de cadastro, antes de aceitar o endereço:

```php
use Pinga\EmailValidation;

$validacao = $pinga->emails->validate('ana@gmial.com');

if ($validacao->isUndeliverable()) {
    $mensagem = $validacao->suggestion !== null
        ? "Você quis dizer {$validacao->suggestion}?"   // reason: likely_typo
        : 'Esse endereço não recebe email. Confira e tente de novo.';
} elseif ($validacao->result === EmailValidation::RESULT_UNKNOWN) {
    // Não deu para confirmar agora: aceite e deixe o envio decidir.
}
```

O retorno é um `Pinga\EmailValidation` imutável com `email`, `result` (`deliverable`,
`undeliverable` ou `unknown`), `reason` (`invalid_syntax`, `likely_typo`, `undeliverable_domain`
ou `null`) e `suggestion`. Endereço recusado é retorno normal, não exceção: a `PingaException` fica
para requisição malformada (`422`, ex.: email vazio), autenticação e limite de taxa. A chamada não
leva `Idempotency-Key`, aceita API key de escopo `send` e não revela se o endereço está na lista de
supressão.

## Recursos

| Recurso | Métodos |
|---|---|
| `$pinga->emails` | `send`, `validate` |
| `$pinga->notifications` | `create`, `list`, `get`, `update`, `delete`, `trigger` |
| `$pinga->templates` | `create`, `list`, `get`, `getBySlug`, `update`, `delete`, `deletionPreflight`, `listVersions`, `publish`, `discardDraft`, `archive`, `unarchive`, `preview`, `diffVersion`, `restoreVersion`, `export`, `exportVersion`, `import` |
| `$pinga->deliveries` | `list`, `get`, `resend`, `listWebhookAttempts` |
| `$pinga->webhooks` | `create`, `list`, `get`, `update`, `delete`, `rotateSecret`, `test`, `listAttempts`, `reactivate`, `replayFailed`, `verifySignature`, `constructEvent` |
| `$pinga->suppressions` | `create`, `list`, `delete` |

Parâmetros e respostas são arrays associativos com os nomes do wire, em `snake_case`, iguais aos
da [referência da API](https://docs.pinga.api.br/referencia/envio/emails/post). Campo novo na
resposta aparece no array e nunca quebra a chamada. Campanhas, listas de contatos, segmentos e
domínios remetentes entram numa versão seguinte.

```php
// Dispara um tipo de notificação
$pinga->notifications->trigger('resgate_de_brinde', [
    'recipient' => ['email' => 'ana@exemplo.com.br', 'name' => 'Ana'],
    'variables' => ['nome' => 'Ana', 'brinde' => 'camiseta tamanho M'],
]);

// Template: update grava rascunho, publish promove à próxima versão
$pinga->templates->update($templateId, ['subject' => 'Seu brinde chegou, {{ nome }}']);
$pinga->templates->publish($templateId, ['change_summary' => 'novo assunto']);

// Status de uma entrega
$entrega = $pinga->deliveries->get($resposta['delivery_id']);
```

## Paginação

Toda listagem devolve um `Pinga\Page`. `$page->data` tem os itens daquela página; um `foreach`
sobre a página percorre todos os itens, e o SDK busca as páginas seguintes por `next_cursor`.

```php
// Todos os bounces, página a página, sob demanda
foreach ($pinga->deliveries->list(['status' => 'bounced', 'limit' => 100]) as $entrega) {
    echo $entrega['id'], PHP_EOL;
}

// Controle manual
$page = $pinga->templates->list(['limit' => 20]);
while ($page->hasNextPage()) {
    $page = $page->nextPage();
}
```

O cursor é opaco: guarde e reenvie `$page->nextCursor` como está (`list(['cursor' => $cursor])`).

## Webhooks

Verifique a assinatura com o **corpo bruto** da requisição, antes de interpretar o JSON:

```php
use Pinga\Exception\WebhookVerificationException;
use Pinga\Webhook;

$segredo = getenv('PINGA_WEBHOOK_SECRET'); // false quando a variável não existe
if ($segredo === false || $segredo === '') {
    throw new RuntimeException('Configuração ausente: defina PINGA_WEBHOOK_SECRET com o segredo do webhook.');
}

try {
    $evento = Webhook::constructEvent(
        file_get_contents('php://input'),
        $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? null,
        $segredo,
    );
    if ($evento['type'] === 'email.bounced') {
        // ...
    }
    http_response_code(204);
} catch (WebhookVerificationException $e) {
    http_response_code(400); // $e->reason diz por quê
}
```

- a comparação é em tempo constante (`hash_equals`);
- assinatura com mais de 5 minutos de diferença do relógio local é recusada (`toleranceSeconds` muda);
- durante a rotação do segredo, passe os dois: `[$novo, $antigo]`. A rotação vale na entrega
  seguinte, sem janela de graça no servidor;
- `Webhook::verifySignature(...)` devolve `true`/`false` em vez de lançar.

No Laravel, use `$request->getContent()` como corpo e `$request->header('X-Webhook-Signature')`.

## Configuração

```php
$pinga = new Pinga\Pinga([
    'api_key' => 'pg_live_...',               // padrão: PINGA_API_KEY
    'base_url' => 'https://api.pinga.api.br', // padrão; ou PINGA_BASE_URL
    'max_retries' => 2,                       // retentativas automáticas por chamada
    'timeout' => 30,                          // segundos, por tentativa
    'http_client' => $guzzle,                 // opcional: um GuzzleHttp\ClientInterface seu
]);
```

Toda chamada aceita, como argumento de opções, um array com `idempotency_key`, `max_retries`,
`timeout` e `headers` (ou um `Pinga\RequestOptions`).

## Idempotência

As operações que a API protege com `Idempotency-Key` (envio, criação de template, publicação e
outras) sempre saem com uma chave:

- passe `idempotency_key` para usar a sua. É o recomendado: uma chave derivada do seu domínio
  (`pedido-8412-recibo`) protege também contra o seu próprio processo reenviar;
- sem ela, o SDK gera uma por chamada e **reaproveita a mesma em todas as retentativas**. Uma
  retentativa automática nunca vira um segundo email.

## Retentativas

O SDK retenta sozinho, até `max_retries` vezes:

- `429`, respeitando o `Retry-After`;
- `5xx` e falha de rede, com backoff exponencial e jitter;
- `409` de "requisição com esta chave em andamento".

Só operação idempotente é retentada: `GET`, ou escrita que leva `Idempotency-Key`. Uma escrita sem
chave falha na primeira tentativa, e a decisão de repetir fica com você.

## Erros

Toda falha de chamada é uma `Pinga\Exception\PingaException`. A API responde erros em
[Problem Details](https://docs.pinga.api.br/convencoes), e o SDK expõe os campos:

```php
use Pinga\Exception\PingaException;

try {
    $pinga->emails->send(['template' => ['slug' => 'boas_vindas'], 'recipient' => ['email' => 'ana@exemplo.com.br']]);
} catch (PingaException $e) {
    $e->type;           // URI estável, ex.: "https://pinga.api.br/errors/validation" — use este para lógica
    $e->status;         // 422 (0 quando o erro nasceu no SDK: rede, timeout)
    $e->title;          // texto para humanos
    $e->detail;
    $e->traceId;        // mande junto ao pedir suporte
    $e->errors;         // validação: campo → mensagens
    $e->variableErrors; // variáveis de template ausentes ou inválidas
}
```

A API key nunca aparece em mensagem de erro nem em log do SDK.

## Segurança e postura pós-quântica

O transporte é TLS até a API. A postura da Pinga em criptografia pós-quântica está descrita na
[página de postura pós-quântica](https://docs.pinga.api.br/seguranca-pos-quantica).

## Desenvolvimento

```bash
composer install
composer test             # testes unitários
composer check:coverage   # gate de cobertura SDK × contrato (openapi/openapi-public.json)
composer sync:contract    # atualiza a cópia vendorizada do contrato publicado
```

Smoke contra uma API de verdade, parametrizado por base URL (pulado sem `PINGA_SMOKE_BASE_URL`):

```bash
# stack de E2E local do monorepo (API em http://localhost:8080)
PINGA_SMOKE_BASE_URL=http://localhost:8080 PINGA_SMOKE_PROVISION=1 composer smoke
```

Toda operação coberta está registrada em `src/Operations.php`. O gate falha quando o contrato ganha
uma operação do escopo sem método no SDK, quando uma operação muda de método, path ou
idempotência, e quando uma entrada do registro não é usada. O workflow `contract-drift` roda o gate
contra o contrato publicado todo dia útil.

## Licença

MIT
