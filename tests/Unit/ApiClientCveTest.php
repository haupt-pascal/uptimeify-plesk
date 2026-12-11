<?php

declare(strict_types=1);

namespace Uptimeify\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Routes, bodies and error codes of the CVE monitor API as documented at
 * https://uptimeify.io/docs/api/monitors/cve-monitors (list-cve-products, create-cve-monitor,
 * update-cve-monitor, get-cve-monitor, get-cve-monitor-quota-preview).
 */
final class ApiClientCveTest extends TestCase
{
    /** @var list<RequestInterface> */
    private array $sent = [];

    public function testListCveProductsReadsAllPages(): void
    {
        $client = $this->clientAnswering(
            new Response(200, [], (string) json_encode(['items' => [['slug' => 'php']], 'total' => 2, 'page' => 1, 'perPage' => 1])),
            new Response(200, [], (string) json_encode(['items' => [['slug' => 'debian']], 'total' => 2, 'page' => 2, 'perPage' => 1])),
        );

        self::assertSame(['php', 'debian'], array_column($client->listCveProducts(), 'slug'));
        self::assertSame('/api/cve-products', $this->sent[0]->getUri()->getPath());
        self::assertStringContainsString('perPage=200', $this->sent[0]->getUri()->getQuery());
    }

    public function testCreateCveMonitorSendsDocumentedBody(): void
    {
        $client = $this->clientAnswering(new Response(201, [], (string) json_encode(['publicId' => 'cve-1', 'products' => []])));

        $created = $client->createCveMonitor('cust-1', 'Plesk host.example', [
            ['productSlug' => 'debian', 'branch' => '12'],
            ['productSlug' => 'nginx', 'version' => '1.26.2'],
        ], false);

        self::assertSame('cve-1', $created['publicId']);
        self::assertSame('POST', $this->sent[0]->getMethod());
        self::assertSame('/api/cve-monitors', $this->sent[0]->getUri()->getPath());
        self::assertSame([
            'customerId' => 'cust-1',
            'name'       => 'Plesk host.example',
            'products'   => [
                ['productSlug' => 'debian', 'branch' => '12'],
                ['productSlug' => 'nginx', 'version' => '1.26.2'],
            ],
        ], json_decode((string) $this->sent[0]->getBody(), true));
    }

    public function testCreateCveMonitorSendsPaidUpgradeConsentOnlyWhenGiven(): void
    {
        $client = $this->clientAnswering(new Response(201, [], '{"publicId":"cve-1"}'));

        $client->createCveMonitor('cust-1', 'n', [['productSlug' => 'plesk']], true);

        self::assertTrue(json_decode((string) $this->sent[0]->getBody(), true)['allowPaidQuotaUpgrade']);
    }

    public function testCreateCveMonitorSendsAllowDuplicateOnlyWhenAsked(): void
    {
        $client = $this->clientAnswering(new Response(201, [], '{"publicId":"cve-1"}'), new Response(201, [], '{"publicId":"cve-2"}'));

        $client->createCveMonitor('cust-1', 'n', [['productSlug' => 'plesk']], false, true);
        $client->createCveMonitor('cust-1', 'n', [['productSlug' => 'plesk']], false);

        self::assertTrue(json_decode((string) $this->sent[0]->getBody(), true)['allowDuplicate']);
        self::assertArrayNotHasKey('allowDuplicate', json_decode((string) $this->sent[1]->getBody(), true));
    }

    public function testDuplicateIsReportedWithTheExistingMonitor(): void
    {
        $client = $this->clientAnswering(new Response(409, [], (string) json_encode([
            'statusCode' => 409,
            'message'    => 'Conflict',
            'data'       => ['code' => 'monitorAlreadyExists', 'existingId' => 42, 'existingPublicId' => 'cve-existing'],
        ])));

        try {
            $client->createCveMonitor('cust-1', 'n', [['productSlug' => 'plesk']], false);
            self::fail('Expected an ApiException');
        } catch (\Modules_Uptimeify_Api_Exception_ApiException $e) {
            self::assertSame(409, $e->getCode());
            self::assertSame('monitorAlreadyExists', $e->apiCode);
            self::assertSame('cve-existing', $e->apiData['existingPublicId']);
        }
    }

    public function testFullQuotaRaisesQuotaExceeded(): void
    {
        $client = $this->clientAnswering(new Response(403, [], (string) json_encode([
            'statusCode' => 403,
            'message'    => 'Forbidden',
            'data'       => ['code' => 'monitorQuotaReached'],
        ])));

        $this->expectException(\Modules_Uptimeify_Api_Exception_QuotaExceededException::class);
        $client->createCveMonitor('cust-1', 'n', [['productSlug' => 'plesk']], false);
    }

    public function testUpdateProductsPatchesTheFullList(): void
    {
        $client = $this->clientAnswering(new Response(200, [], '{"publicId":"cve-1"}'));

        $client->updateCveMonitorProducts('cve-1', [['productSlug' => 'plesk', 'version' => '18.0.75']], false);

        self::assertSame('PATCH', $this->sent[0]->getMethod());
        self::assertSame('/api/cve-monitors/cve-1', $this->sent[0]->getUri()->getPath());
        self::assertSame(
            ['products' => [['productSlug' => 'plesk', 'version' => '18.0.75']]],
            json_decode((string) $this->sent[0]->getBody(), true),
        );
    }

    public function testGetCveMonitorNotFoundKeepsTheStatus(): void
    {
        $client = $this->clientAnswering(new Response(404, [], (string) json_encode([
            'statusCode' => 404,
            'message'    => 'Not found',
            'data'       => ['code' => 'cveMonitorNotFound'],
        ])));

        try {
            $client->getCveMonitor('cve-gone');
            self::fail('Expected an ApiException');
        } catch (\Modules_Uptimeify_Api_Exception_ApiException $e) {
            self::assertSame(404, $e->getCode());
            self::assertSame('/api/cve-monitors/cve-gone', $this->sent[0]->getUri()->getPath());
        }
    }

    public function testQuotaPreviewQuery(): void
    {
        $client = $this->clientAnswering(
            new Response(200, [], '{"slotsBefore":0,"slotsAfter":2,"delta":2,"crossesBlock":true,"quotaUsed":3,"quotaTotal":25,"quotaFull":false,"autoUpgrade":null}'),
            new Response(200, [], '{"slotsBefore":1,"slotsAfter":1,"delta":0}'),
        );

        self::assertSame(2, $client->cveQuotaPreview(11)['slotsAfter']);
        $client->cveQuotaPreview(4, 'cve-1');

        self::assertSame('/api/cve-monitors/quota-preview', $this->sent[0]->getUri()->getPath());
        self::assertSame('productCount=11', $this->sent[0]->getUri()->getQuery());
        self::assertSame('productCount=4&monitorId=cve-1', $this->sent[1]->getUri()->getQuery());
    }

    private function clientAnswering(Response ...$responses): \Modules_Uptimeify_Api_Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
            $this->sent[] = $request;
            return $request;
        }));

        return new \Modules_Uptimeify_Api_Client('wsm_test', new GuzzleClient(['handler' => $stack, 'http_errors' => false]));
    }
}
