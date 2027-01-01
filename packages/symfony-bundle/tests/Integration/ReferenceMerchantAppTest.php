<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Ucp\Example\Bootstrap\Kernel as BootstrapKernel;
use Ucp\Example\Merchant\Kernel as MerchantKernel;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Security\PkceVerifier;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalPlatformProfileCacheRepository;
use Ucp\Sdk\Tests\Support\WireJson;

final class ReferenceMerchantAppTest extends TestCase
{
    private const AGENT_PROFILE_URI = 'https://127.0.0.1/.well-known/ucp';

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/ucp-ref-app-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir . '/state', 0o777, true);
        mkdir($this->tmpDir . '/cache', 0o777, true);
    }

    protected function tearDown(): void
    {
        foreach ([
            'UCP_MERCHANT_STATE_DIR',
            'UCP_MERCHANT_CACHE_DIR',
            'UCP_MERCHANT_BASE_URI',
            'UCP_SIGNATURE_POLICY',
            'UCP_PLATFORM_POLICY',
            'UCP_RESPONSE_SIGNING',
            'UCP_PROFILE_FETCHING_DEV_MODE',
            'SIMULATION_SECRET',
        ] as $var) {
            putenv($var);
            unset($_ENV[$var], $_SERVER[$var]);
        }

        $this->removeDirectory($this->tmpDir);
    }

    #[Test]
    public function bootstrapAppServesDiscoveryAndCatalog(): void
    {
        putenv('UCP_PROFILE_FETCHING_DEV_MODE=1');
        $kernel = new BootstrapKernel('test_' . bin2hex(random_bytes(4)), false);
        $kernel->boot();

        try {
            $app = new Application($kernel);
            $this->runCommand($app, 'ucp:storage:bootstrap');
            $this->seedAgentProfile($kernel->getProjectDir() . '/var/ucp.sqlite', '2026-08-25');

            $disc = $kernel->handle(Request::create('http://127.0.0.1:8080/.well-known/ucp', 'GET'));
            self::assertSame(200, $disc->getStatusCode());

            $search = $kernel->handle(Request::create(
                'http://127.0.0.1:8080/ucp/v1/catalog/search',
                'POST',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_UCP_AGENT' => sprintf('profile="%s"', self::AGENT_PROFILE_URI),
                ],
                '{"query":"mug"}',
            ));
            self::assertSame(200, $search->getStatusCode(), (string) $search->getContent());
            $body = json_decode((string) $search->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($body);
            self::assertIsArray($body['products']);
            self::assertCount(1, $body['products']);
        } finally {
            $kernel->shutdown();
        }
    }

    #[Test]
    public function simulationEndpointRefusesEveryCallerWhenNoSecretIsConfigured(): void
    {
        putenv('UCP_MERCHANT_STATE_DIR=' . $this->tmpDir . '/state');
        putenv('UCP_MERCHANT_CACHE_DIR=' . $this->tmpDir . '/cache');
        putenv('UCP_MERCHANT_BASE_URI=https://merchant.ucp.test');

        $kernel = new MerchantKernel('test_' . bin2hex(random_bytes(4)), false);
        $kernel->boot();

        try {
            $withoutHeader = $kernel->handle(Request::create(
                'https://merchant.ucp.test/simulation/orders/order-1/advance',
                'POST',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: '{"event_type":"shipped","webhook_url":"https://attacker.example/hook"}',
            ));
            self::assertSame(403, $withoutHeader->getStatusCode(), (string) $withoutHeader->getContent());

            $withEmptyHeader = $kernel->handle(Request::create(
                'https://merchant.ucp.test/simulation/orders/order-1/advance',
                'POST',
                server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIMULATION_SECRET' => ''],
                content: '{"event_type":"shipped"}',
            ));
            self::assertSame(403, $withEmptyHeader->getStatusCode(), (string) $withEmptyHeader->getContent());
        } finally {
            $kernel->shutdown();
        }
    }

    #[Test]
    public function referenceMerchantServesBothSpecVersionsAllCapabilitiesAndMcp(): void
    {
        putenv('UCP_MERCHANT_STATE_DIR=' . $this->tmpDir . '/state');
        putenv('UCP_MERCHANT_CACHE_DIR=' . $this->tmpDir . '/cache');
        putenv('UCP_MERCHANT_BASE_URI=https://merchant.ucp.test');
        putenv('UCP_SIGNATURE_POLICY=log');
        putenv('UCP_PLATFORM_POLICY=all');
        putenv('UCP_PROFILE_FETCHING_DEV_MODE=1');
        putenv('UCP_RESPONSE_SIGNING=1');
        putenv('SIMULATION_SECRET=sim-secret');

        $kernel = new MerchantKernel('test_' . bin2hex(random_bytes(4)), false);
        $kernel->boot();

        try {
            $app = new Application($kernel);
            $this->runCommand($app, 'ucp:storage:bootstrap');
            $this->runCommand($app, 'ucp:signing-keys:generate', ['--alg' => 'ES256']);
            $this->runCommand($app, 'ucp:signing-keys:generate', ['--alg' => 'ES384']);
            $this->runCommand($app, 'ucp:signing-keys:generate', ['--alg' => 'Ed25519']);
            $this->runCommand($app, 'ucp:profile:validate');

            $sqlitePath = $this->tmpDir . '/state/ucp_sdk.sqlite';
            $this->seedAgentProfile($sqlitePath, '2026-08-25', self::AGENT_PROFILE_URI);
            $this->seedAgentProfile($sqlitePath, '2026-04-08', 'https://127.0.0.1/.well-known/ucp/2026-04-08');

            // 1. Multi-version discovery
            $primary = $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/.well-known/ucp', 200);
            self::assertIsArray($primary['ucp']);
            self::assertSame('2026-08-25', $primary['ucp']['version']);
            self::assertSame(['2026-04-08' => 'https://merchant.ucp.test/.well-known/ucp/2026-04-08'], $primary['ucp']['supported_versions']);
            self::assertIsArray($primary['keys']);
            self::assertCount(3, $primary['keys']);
            self::assertSame([
                'dev.ucp.demo.card' => [[
                    'version' => '2026-08-25',
                    'id' => 'demo_card',
                    'config' => ['supported_networks' => ['visa', 'mastercard', 'amex'], 'supports_3ds2' => true],
                    'available_instruments' => [['type' => 'card']],
                ]],
                'dev.ucp.demo.wallet' => [['version' => '2026-08-25', 'id' => 'demo_wallet', 'config' => ['wallet_type' => 'demo_pay']]],
            ], $primary['ucp']['payment_handlers']);

            $legacy = $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/.well-known/ucp/2026-04-08', 200);
            self::assertIsArray($legacy['ucp']);
            self::assertSame('2026-04-08', $legacy['ucp']['version']);
            self::assertIsArray($legacy['signing_keys']);
            self::assertCount(3, $legacy['signing_keys']);

            // Each release advertises AP2 under its own id, once.
            $primaryCapabilities = $primary['ucp']['capabilities'];
            $legacyCapabilities = $legacy['ucp']['capabilities'];
            self::assertIsArray($primaryCapabilities);
            self::assertIsArray($legacyCapabilities);
            self::assertIsArray($primaryCapabilities['dev.ucp.common.payment.ap2_mandate'] ?? null);
            self::assertCount(1, $primaryCapabilities['dev.ucp.common.payment.ap2_mandate']);
            self::assertArrayNotHasKey('dev.ucp.shopping.ap2_mandate', $primaryCapabilities);
            self::assertIsArray($legacyCapabilities['dev.ucp.shopping.ap2_mandate'] ?? null);
            self::assertCount(1, $legacyCapabilities['dev.ucp.shopping.ap2_mandate']);
            self::assertArrayNotHasKey('dev.ucp.common.payment.ap2_mandate', $legacyCapabilities);

            // Each release advertises the MCP endpoint that serves it.
            $mcpEndpoints = [];
            foreach (['2026-08-25' => $primary, '2026-04-08' => $legacy] as $version => $profile) {
                self::assertIsArray($profile['ucp']['services']);
                $services = $profile['ucp']['services']['dev.ucp.shopping'] ?? null;
                self::assertIsArray($services);
                foreach ($services as $service) {
                    self::assertIsArray($service);
                    if (($service['transport'] ?? null) === 'mcp') {
                        $mcpEndpoints[$version] = $service['endpoint'] ?? null;
                    }
                }
            }

            self::assertSame([
                '2026-08-25' => 'https://merchant.ucp.test/ucp/mcp',
                '2026-04-08' => 'https://merchant.ucp.test/ucp/2026-04-08/mcp',
            ], $mcpEndpoints);

            // Capability config reaches the Business declaration in both releases.
            foreach ([$primaryCapabilities, $legacyCapabilities] as $capabilities) {
                $config = [];
                foreach (['dev.ucp.shopping.permalink', 'dev.ucp.common.identity_linking'] as $name) {
                    $declarations = $capabilities[$name] ?? null;
                    self::assertIsArray($declarations);
                    self::assertIsArray($declarations[0] ?? null);
                    $config[$name] = $declarations[0]['config'] ?? null;
                }

                self::assertSame([
                    'dev.ucp.shopping.permalink' => ['endpoint' => 'https://merchant.ucp.test/ucp/v1/permalink'],
                    'dev.ucp.common.identity_linking' => ['scopes' => ['dev.ucp.shopping.order:read' => []]],
                ], $config);
            }

            // 2. Catalog on BOTH 2026-08-25 and 2026-04-08 (zero version branches in provider)
            $search25 = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/catalog/search', 200, ['query' => 'jacket']);
            self::assertIsArray($search25['products']);
            self::assertCount(1, $search25['products']);

            $search08 = $this->jsonRequest(
                $kernel,
                'POST',
                'https://merchant.ucp.test/ucp/2026-04-08/v1/catalog/search',
                200,
                ['query' => 'jacket'],
                'https://127.0.0.1/.well-known/ucp/2026-04-08',
            );
            self::assertIsArray($search08['products']);
            self::assertCount(1, $search08['products']);

            // 3. Cart + discounts + invalid code + unknown cart (200 not_found) + out-of-stock
            $cart = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/carts', 201, [
                'line_items' => [['item' => ['id' => 'sku-jacket-m'], 'quantity' => 1]],
                'discounts' => ['codes' => ['SAVE10', 'BOGUS']],
            ]);
            self::assertIsString($cart['id']);
            $cartId = $cart['id'];
            self::assertIsArray($cart['discounts']);
            self::assertNotEmpty($cart['messages']);

            // An update without `discounts.codes` keeps the cart's codes; `codes: []` clears them.
            $kept = $this->jsonRequest($kernel, 'PUT', 'https://merchant.ucp.test/ucp/v1/carts/' . $cartId, 200, [
                'line_items' => [['item' => ['id' => 'sku-jacket-m'], 'quantity' => 2]],
            ]);
            self::assertIsArray($kept['discounts']);
            self::assertSame(['SAVE10', 'BOGUS'], $kept['discounts']['codes']);

            $cleared = $this->jsonRequest($kernel, 'PUT', 'https://merchant.ucp.test/ucp/v1/carts/' . $cartId, 200, [
                'line_items' => [['item' => ['id' => 'sku-jacket-m'], 'quantity' => 1]],
                'discounts' => ['codes' => []],
            ]);
            self::assertSame([], $cleared['discounts'] ?? []);

            $cart = $this->jsonRequest($kernel, 'PUT', 'https://merchant.ucp.test/ucp/v1/carts/' . $cartId, 200, [
                'line_items' => [['item' => ['id' => 'sku-jacket-m'], 'quantity' => 1]],
                'discounts' => ['codes' => ['SAVE10', 'BOGUS']],
            ]);
            self::assertIsArray($cart['discounts']);

            $missingCart = $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/ucp/v1/carts/does-not-exist', 200);
            self::assertIsArray($missingCart['ucp']);
            self::assertSame('error', $missingCart['ucp']['status']);

            $oosCart = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/carts', 200, [
                'line_items' => [['item' => ['id' => 'sku-out-of-stock'], 'quantity' => 1]],
            ]);
            self::assertIsArray($oosCart['ucp']);
            self::assertSame('error', $oosCart['ucp']['status']);

            // 4. Checkout (cart-to-checkout, payment handlers, 3DS2 action trigger, then capture -> order)
            $checkout = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/checkout-sessions', 201, [
                'cart_id' => $cartId,
                'line_items' => [],
                'buyer' => ['email' => 'alex@example.com'],
            ]);
            self::assertIsString($checkout['id']);
            $checkoutId = $checkout['id'];
            // The cart's codes carry forward (discount.md, "Cart-to-checkout continuity"), and an
            // update without `discounts.codes` keeps them, as on the cart.
            self::assertIsArray($checkout['discounts']);
            self::assertSame(['SAVE10', 'BOGUS'], $checkout['discounts']['codes']);
            self::assertIsArray($checkout['discounts']['applied']);
            self::assertCount(1, $checkout['discounts']['applied']);
            $keptCheckout = $this->jsonRequest($kernel, 'PUT', 'https://merchant.ucp.test/ucp/v1/checkout-sessions/' . $checkoutId, 200, [
                'line_items' => [['item' => ['id' => 'sku-jacket-m'], 'quantity' => 1]],
                'buyer' => ['email' => 'alex@example.com'],
            ]);
            self::assertIsArray($keptCheckout['discounts']);
            self::assertSame(['SAVE10', 'BOGUS'], $keptCheckout['discounts']['codes']);
            self::assertIsArray($checkout['ucp']);
            // The agent profile lists no payment handlers; the business's own still reach the response.
            self::assertIsArray($checkout['ucp']['payment_handlers']);
            self::assertSame(['dev.ucp.demo.card', 'dev.ucp.demo.wallet'], array_keys($checkout['ucp']['payment_handlers']));
            $card = $checkout['ucp']['payment_handlers']['dev.ucp.demo.card'];
            self::assertIsArray($card);
            self::assertIsArray($card[0]);
            self::assertSame([['type' => 'card']], $card[0]['available_instruments']);

            $challenge = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/checkout-sessions/' . $checkoutId . '/complete', 200, [
                'payment' => [
                    'instruments' => [[
                        'id' => 'inst_1',
                        'handler_id' => 'demo_card',
                        'type' => 'card',
                        'credential' => ['type' => 'token', 'token' => 'tok_3ds2_challenge'],
                    ]],
                ],
            ]);
            self::assertSame('requires_escalation', $challenge['status']);
            self::assertIsArray($challenge['actions']);

            $completed = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/checkout-sessions/' . $checkoutId . '/complete', 200, [
                'payment' => [
                    'instruments' => [[
                        'id' => 'inst_1',
                        'handler_id' => 'demo_card',
                        'type' => 'card',
                        'credential' => ['type' => 'token', 'token' => 'tok_ok'],
                    ]],
                ],
            ]);
            self::assertSame('completed', $completed['status']);
            self::assertIsArray($completed['order']);
            self::assertIsString($completed['order']['id']);
            $orderId = $completed['order']['id'];

            // 5. Order retrieval + simulation advance. The demo gates dev.ucp.shopping.order:read, so
            // reading the order needs a linked buyer.
            $anonymous = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/v1/orders/' . $orderId, 'GET', [], [], [], [
                'HTTP_UCP_AGENT' => sprintf('profile="%s"', self::AGENT_PROFILE_URI),
            ]));
            self::assertSame(401, $anonymous->getStatusCode(), (string) $anonymous->getContent());
            self::assertSame(
                'Bearer realm="https://merchant.ucp.test", resource_metadata="https://merchant.ucp.test/.well-known/oauth-protected-resource"',
                $anonymous->headers->get('WWW-Authenticate'),
            );
            $accessToken = $this->linkBuyer($kernel, 'dev.ucp.shopping.order:read');
            $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/ucp/v1/orders/' . $orderId, 401, null, self::AGENT_PROFILE_URI, 'not-a-token');
            $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/ucp/v1/orders/' . $orderId, 403, null, self::AGENT_PROFILE_URI, $this->linkBuyer($kernel, ''));
            $order = $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/ucp/v1/orders/' . $orderId, 200, null, self::AGENT_PROFILE_URI, $accessToken);
            self::assertSame($orderId, $order['id']);
            $revoked = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/v1/oauth/revoke', 'POST', ['token' => $accessToken, 'client_id' => 'https://127.0.0.1/.well-known/ucp']));
            self::assertSame(200, $revoked->getStatusCode(), (string) $revoked->getContent());
            $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/ucp/v1/orders/' . $orderId, 401, null, self::AGENT_PROFILE_URI, $accessToken);

            $sim = $kernel->handle(Request::create(
                'https://merchant.ucp.test/simulation/orders/' . $orderId . '/advance',
                'POST',
                [],
                [],
                [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIMULATION_SECRET' => 'sim-secret'],
                '{"event_type":"shipped"}',
            ));
            self::assertSame(200, $sim->getStatusCode(), (string) $sim->getContent());

            // 6. Optional capabilities: locations, permalink, embedded, MCP
            $locations = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/locations/search', 200, ['query' => 'Berlin']);
            self::assertIsArray($locations['locations']);
            self::assertCount(1, $locations['locations']);

            $answer = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/ask', 200, ['query' => 'Do you ship to Austria?']);
            self::assertSame(['plain' => 'We ship within Germany and Austria.'], $answer['answer']);

            $answer08 = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/2026-04-08/v1/ask', 404, ['query' => 'Do you ship to Austria?'], 'https://127.0.0.1/.well-known/ucp/2026-04-08');
            self::assertSame('endpoint_not_found', $answer08['code'] ?? null);

            // Location exists only in 2026-08-25: every 2026-04-08 surface leaves it out, and a
            // request for it is a route nobody registered, not a negotiation failure.
            $locations08 = $this->jsonRequest(
                $kernel,
                'POST',
                'https://merchant.ucp.test/ucp/2026-04-08/v1/locations/search',
                404,
                ['query' => 'Berlin'],
                'https://127.0.0.1/.well-known/ucp/2026-04-08',
            );
            self::assertSame('endpoint_not_found', $locations08['code'] ?? null);

            $card25 = $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/.well-known/agent-card.json', 200);
            $card08 = $this->jsonRequest($kernel, 'GET', 'https://merchant.ucp.test/ucp/2026-04-08/agent-card.json', 200);
            self::assertIsArray($card25['skills']);
            self::assertIsArray($card08['skills']);
            self::assertContains('search_locations', array_column($card25['skills'], 'id'));
            self::assertNotContains('search_locations', array_column($card08['skills'], 'id'));
            self::assertContains('search_catalog', array_column($card08['skills'], 'id'));

            $permalink = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/v1/permalink/sku-jacket-m:1', 'GET'));
            self::assertSame(303, $permalink->getStatusCode());

            // The demo authorization only redirects a platform back to the origin of its client_id.
            $authorize = 'https://merchant.ucp.test/ucp/v1/oauth/authorize?response_type=code&client_id=' . rawurlencode('https://agent.example/profile.json')
                . '&code_challenge_method=S256&code_challenge=' . rawurlencode(PkceVerifier::challengeFor(str_repeat('v', 43))) . '&redirect_uri=';
            $linked = $kernel->handle(Request::create($authorize . rawurlencode('https://agent.example/cb'), 'GET'));
            self::assertSame(302, $linked->getStatusCode());
            self::assertStringStartsWith('https://agent.example/cb?code=', (string) $linked->headers->get('Location'));
            $foreign = $kernel->handle(Request::create($authorize . rawurlencode('https://attacker.example/cb'), 'GET'));
            self::assertSame(400, $foreign->getStatusCode());
            self::assertFalse($foreign->headers->has('Location'));

            $embedded = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/embedded/checkout/' . $checkoutId, 'GET'));
            self::assertSame(200, $embedded->getStatusCode());
            self::assertStringContainsString('frame-ancestors', (string) $embedded->headers->get('Content-Security-Policy'));
            self::assertFalse($embedded->headers->has('X-Frame-Options'));

            // 7. AP2 negotiation: create_checkout seals merchant_authorization and complete without mandate refuses
            $ap2AgentUri = 'https://127.0.0.1/ap2-agent.json';
            $this->seedAgentProfile($sqlitePath, '2026-08-25', $ap2AgentUri, true);
            $ap2Checkout = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/checkout-sessions', 201, [
                'line_items' => [['item' => ['id' => 'sku-jacket-m'], 'quantity' => 1]],
            ], $ap2AgentUri);
            self::assertIsArray($ap2Checkout['ap2'] ?? null);
            self::assertIsString($ap2Checkout['ap2']['merchant_authorization'] ?? null);
            self::assertIsString($ap2Checkout['id'] ?? null);
            self::assertSame('ready_for_complete', $ap2Checkout['status']);
            self::assertArrayNotHasKey('messages', $ap2Checkout);

            $ap2Refused = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/v1/checkout-sessions/' . $ap2Checkout['id'] . '/complete', 200, [
                'payment' => [
                    'instruments' => [[
                        'id' => 'inst_1',
                        'handler_id' => 'demo_card',
                        'type' => 'card',
                        'credential' => ['type' => 'token', 'token' => 'tok_ok'],
                    ]],
                ],
            ], $ap2AgentUri);
            self::assertIsArray($ap2Refused['ucp'] ?? null);
            self::assertSame('error', $ap2Refused['ucp']['status'] ?? null);

            $mcpList = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/mcp', 200, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/list',
                'params' => [],
            ]);
            self::assertIsArray($mcpList['result']);
            self::assertIsArray($mcpList['result']['tools']);
            self::assertContains('search_locations', array_column($mcpList['result']['tools'], 'name'));

            $mcpList08 = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/2026-04-08/mcp', 200, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/list',
                'params' => [],
            ], 'https://127.0.0.1/.well-known/ucp/2026-04-08');
            self::assertIsArray($mcpList08['result']);
            self::assertIsArray($mcpList08['result']['tools']);
            self::assertNotContains('search_locations', array_column($mcpList08['result']['tools'], 'name'));
            self::assertNotContains('lookup_locations', array_column($mcpList08['result']['tools'], 'name'));
            self::assertContains('search_catalog', array_column($mcpList08['result']['tools'], 'name'));

            $mcpCall = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/mcp', 200, [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'tools/call',
                'params' => ['name' => 'search_catalog', 'arguments' => [
                    'meta' => ['ucp-agent' => ['profile' => self::AGENT_PROFILE_URI]],
                    'catalog' => ['query' => 'socks'],
                ]],
            ]);
            self::assertSame(2, $mcpCall['id'] ?? null);
            self::assertIsArray($mcpCall['result']);
            self::assertArrayNotHasKey('error', $mcpCall);
            self::assertIsArray($mcpCall['result']['structuredContent']);
            self::assertIsArray($mcpCall['result']['structuredContent']['products'] ?? null);
            self::assertNotEmpty($mcpCall['result']['structuredContent']['products']);
        } finally {
            $kernel->shutdown();
        }
    }

    #[Test]
    public function referenceMcpEndpointRunsSessionMethodsThroughTheKernel(): void
    {
        $kernel = $this->bootMcpMerchant('log');
        $post = static fn (string $body, string $path = '/ucp/mcp', string $agent = self::AGENT_PROFILE_URI): \Symfony\Component\HttpFoundation\Response => $kernel->handle(
            Request::create('https://merchant.ucp.test' . $path, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_UCP_AGENT' => sprintf('profile="%s"', $agent)], $body),
        );

        try {
            $notification = $post('{"jsonrpc":"2.0","method":"notifications/initialized"}');
            self::assertSame(202, $notification->getStatusCode(), (string) $notification->getContent());
            self::assertSame('', (string) $notification->getContent());

            $initialize = WireJson::object((string) $post('{"jsonrpc":"2.0","id":"init-1","method":"initialize","params":{}}', '/ucp/2026-04-08/mcp', 'https://127.0.0.1/.well-known/ucp/2026-04-08')->getContent());
            self::assertSame('init-1', WireJson::at($initialize, 'id'));
            self::assertSame('2026-04-08', WireJson::at($initialize, 'result', 'serverInfo', 'version'));

            // The kernel decodes the body: malformed JSON is a parse error, not an invalid request.
            $malformed = WireJson::object((string) $post('{"jsonrpc":"2.0","method":')->getContent());
            self::assertSame(-32700, WireJson::at($malformed, 'error', 'code'));

            // The body-size limit applies to session methods too.
            $oversized = $post(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['pad' => str_repeat('x', 262_144)]], \JSON_THROW_ON_ERROR));
            self::assertSame(413, $oversized->getStatusCode());
            self::assertStringContainsString('payload_too_large', (string) $oversized->getContent());

            $unknown = WireJson::object((string) $post('{"jsonrpc":"2.0","id":7,"method":"resources/list"}')->getContent());
            self::assertSame(7, WireJson::at($unknown, 'id'));
            self::assertSame(-32601, WireJson::at($unknown, 'error', 'code'));

            $tools = WireJson::at(WireJson::object((string) $post('{"jsonrpc":"2.0","id":1,"method":"tools/list"}')->getContent()), 'result', 'tools');
            self::assertIsArray($tools);
            $schemas = array_column($tools, 'inputSchema', 'name');
            self::assertSame(['ucp-agent', 'idempotency-key'], WireJson::at($schemas, 'complete_checkout', 'properties', 'meta', 'required'));
            self::assertSame(['ucp-agent'], WireJson::at($schemas, 'create_checkout', 'properties', 'meta', 'required'));
        } finally {
            $kernel->shutdown();
        }
    }

    #[Test]
    public function referenceMcpEndpointRefusesAnUnsignedSessionMethodUnderTheStrictPolicy(): void
    {
        $kernel = $this->bootMcpMerchant('strict');

        try {
            $response = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/mcp', 'POST', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_UCP_AGENT' => sprintf('profile="%s"', self::AGENT_PROFILE_URI),
            ], '{"jsonrpc":"2.0","id":"init-1","method":"initialize","params":{}}'));
            $body = WireJson::object((string) $response->getContent());

            self::assertSame(401, $response->getStatusCode(), (string) $response->getContent());
            self::assertSame('init-1', WireJson::at($body, 'id'));
            self::assertSame('signature_missing', WireJson::at($body, 'error', 'data', 'code'));
        } finally {
            $kernel->shutdown();
        }
    }

    /**
     * The cart schema lets an empty `line_items` through, so the codec is what refuses it. A
     * caller's mistake must come back as `invalid_request` naming the member on every transport,
     * not as an `internal_error` that tells the agent nothing.
     */
    #[Test]
    public function anEmptyCartIsRefusedAsAnInvalidRequestOnEveryTransport(): void
    {
        $kernel = $this->bootMcpMerchant('log');
        // The merchant signs every response, refusals included.
        $this->runCommand(new Application($kernel), 'ucp:signing-keys:generate', ['--alg' => 'ES256']);
        $message = '"/line_items" must hold at least one item.';
        $refusal = [
            'code' => 'invalid_request',
            'content' => $message,
            'messages' => [['type' => 'error', 'code' => 'invalid_request', 'content' => $message, 'severity' => 'unrecoverable', 'path' => '/line_items']],
        ];

        try {
            foreach ([['POST', '/ucp/v1/carts'], ['PUT', '/ucp/v1/carts/cart-1']] as [$method, $path]) {
                self::assertSame($refusal, $this->jsonRequest($kernel, $method, 'https://merchant.ucp.test' . $path, 422, ['line_items' => []]), $method);
            }

            foreach (['create_cart' => [], 'update_cart' => ['id' => 'cart-1']] as $tool => $arguments) {
                $mcp = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/mcp', 422, [
                    'jsonrpc' => '2.0',
                    'id' => $tool,
                    'method' => 'tools/call',
                    'params' => ['name' => $tool, 'arguments' => [
                        'meta' => ['ucp-agent' => ['profile' => self::AGENT_PROFILE_URI]],
                        'cart' => ['line_items' => []],
                    ] + $arguments],
                ]);
                self::assertSame($tool, WireJson::at($mcp, 'id'));
                self::assertSame(-32602, WireJson::at($mcp, 'error', 'code'), $tool);
                self::assertSame($refusal, WireJson::at($mcp, 'error', 'data'), $tool);
            }

            $a2a = $this->jsonRequest($kernel, 'POST', 'https://merchant.ucp.test/ucp/a2a', 422, [
                'jsonrpc' => '2.0',
                'id' => 'a2a-1',
                'method' => 'message/send',
                'params' => ['message' => [
                    'role' => 'user',
                    'kind' => 'message',
                    'messageId' => 'm-empty-cart',
                    'contextId' => 'c-empty-cart',
                    'parts' => [['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_cart', 'a2a.ucp.payload' => ['line_items' => []]]]],
                ]],
            ]);
            self::assertSame('a2a-1', WireJson::at($a2a, 'id'));
            self::assertSame(-32602, WireJson::at($a2a, 'error', 'code'));
            self::assertSame($refusal, WireJson::at($a2a, 'error', 'data'));
        } finally {
            $kernel->shutdown();
        }
    }

    private function bootMcpMerchant(string $signaturePolicy): MerchantKernel
    {
        putenv('UCP_MERCHANT_STATE_DIR=' . $this->tmpDir . '/state');
        putenv('UCP_MERCHANT_CACHE_DIR=' . $this->tmpDir . '/cache');
        putenv('UCP_MERCHANT_BASE_URI=https://merchant.ucp.test');
        putenv('UCP_SIGNATURE_POLICY=' . $signaturePolicy);
        putenv('UCP_PLATFORM_POLICY=all');
        putenv('UCP_PROFILE_FETCHING_DEV_MODE=1');

        $kernel = new MerchantKernel('test_' . bin2hex(random_bytes(4)), false);
        $kernel->boot();
        $this->runCommand(new Application($kernel), 'ucp:storage:bootstrap');
        $sqlitePath = $this->tmpDir . '/state/ucp_sdk.sqlite';
        $this->seedAgentProfile($sqlitePath, '2026-08-25', self::AGENT_PROFILE_URI);
        $this->seedAgentProfile($sqlitePath, '2026-04-08', 'https://127.0.0.1/.well-known/ucp/2026-04-08');

        return $kernel;
    }

    private function seedAgentProfile(
        string $sqlitePath,
        string $version,
        string $uri = self::AGENT_PROFILE_URI,
        bool $includeAp2 = false,
    ): void {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $sqlitePath]);
        $repo = new DoctrineDbalPlatformProfileCacheRepository($connection);
        $capabilities = [];

        foreach (UcpCapability::cases() as $cap) {
            if (! $includeAp2 && in_array($cap, [UcpCapability::PaymentAp2Mandate, UcpCapability::Ap2MandateLegacy], true)) {
                continue;
            }

            if ($version === '2026-04-08' && in_array($cap, [UcpCapability::LocationSearch, UcpCapability::LocationLookup, UcpCapability::PaymentAp2Mandate, UcpCapability::Ask], true)) {
                continue;
            }

            if ($version === '2026-08-25' && $cap === UcpCapability::Ap2MandateLegacy) {
                continue;
            }

            $capabilities[$cap->value] = [[
                'version' => $version,
                'spec' => sprintf('https://ucp.dev/%s/specification/reference', $version),
                'schema' => sprintf('https://ucp.dev/%s/schemas/shopping/checkout.json', $version),
            ]];
        }

        $doc = [
            'ucp' => [
                'version' => $version,
                'services' => new \stdClass(),
                'capabilities' => $capabilities,
                'payment_handlers' => new \stdClass(),
            ],
        ];

        $repo->save(new CachedDocument($uri, json_encode($doc, \JSON_THROW_ON_ERROR), time() + 3600));
        $connection->close();
    }

    /**
     * @param array<string, mixed> $input
     */
    private function runCommand(Application $app, string $name, array $input = []): void
    {
        $tester = new CommandTester($app->find($name));
        self::assertSame(0, $tester->execute($input), $tester->getDisplay());
    }

    /**
     * Runs the demo's authorization code flow for the test platform, whose `client_id` shares the
     * origin of its profile, and returns the access token.
     */
    private function linkBuyer(MerchantKernel $kernel, string $scope): string
    {
        $verifier = str_repeat('v', 43);
        $clientId = 'https://127.0.0.1/.well-known/ucp';
        $authorized = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/v1/oauth/authorize', 'GET', [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => 'https://127.0.0.1/cb',
            'code_challenge' => PkceVerifier::challengeFor($verifier),
            'code_challenge_method' => 'S256',
            'scope' => $scope,
        ]));
        self::assertSame(302, $authorized->getStatusCode(), (string) $authorized->getContent());
        parse_str((string) parse_url((string) $authorized->headers->get('Location'), \PHP_URL_QUERY), $query);
        self::assertIsString($query['code'] ?? null);

        $token = $kernel->handle(Request::create('https://merchant.ucp.test/ucp/v1/oauth/token', 'POST', [
            'grant_type' => 'authorization_code',
            'code' => $query['code'],
            'client_id' => $clientId,
            'redirect_uri' => 'https://127.0.0.1/cb',
            'code_verifier' => $verifier,
        ]));
        self::assertSame(200, $token->getStatusCode(), (string) $token->getContent());
        $tokenData = json_decode((string) $token->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($tokenData);
        self::assertIsString($tokenData['access_token']);

        return $tokenData['access_token'];
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function jsonRequest(
        MerchantKernel $kernel,
        string $method,
        string $uri,
        int $expectedStatus,
        ?array $payload = null,
        string $agentProfileUri = self::AGENT_PROFILE_URI,
        ?string $accessToken = null,
    ): array {
        $content = $payload !== null ? json_encode($payload, \JSON_THROW_ON_ERROR) : '';
        $bearer = $accessToken !== null ? ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken] : [];
        $response = $kernel->handle(Request::create(
            $uri,
            $method,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_UCP_AGENT' => sprintf('profile="%s"', $agentProfileUri),
            ] + $bearer,
            $content,
        ));
        self::assertSame($expectedStatus, $response->getStatusCode(), sprintf('%s %s => %s', $method, $uri, (string) $response->getContent()));

        $decoded = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if (! $item instanceof \SplFileInfo) {
                continue;
            }

            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
