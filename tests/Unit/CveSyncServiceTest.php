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
 * The server CVE monitor: created only on confirmation, owned by the configured server
 * customer, and afterwards kept in step by the scheduler, which only ever touches the
 * monitor id stored in Settings and only the products the extension itself detects.
 */
final class CveSyncServiceTest extends TestCase
{
    /** @var list<RequestInterface> */
    private array $sent = [];

    /** @var array{osName:?string, osVersion:?string, pleskVersion:?string, components:array<string, string>} */
    private array $inventory = [
        'osName'       => 'Debian',
        'osVersion'    => '12.8',
        'pleskVersion' => '18.0.74',
        'components'   => ['nginx' => '1.26.2-1.debian12', 'postfix' => '3.7.11-0+deb12u1'],
    ];

    protected function setUp(): void
    {
        \pm_Settings::reset();
        $catalog = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/cve-products.json'), true);
        \Modules_Uptimeify_Settings::setCveCatalogCache($catalog['items'], time());
    }

    public function testMaintainWithoutStoredMonitorSendsNothing(): void
    {
        self::assertSame('none', $this->service()->maintain());
        self::assertSame([], $this->sent);
    }

    public function testMaintainLeavesAnUnchangedMonitorAlone(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');

        $status = $this->service(new Response(200, [], (string) json_encode($this->monitor([
            ['debian', '12', null, 'high'],
            ['plesk', null, '18.0.74', 'high'],
            ['nginx', null, '1.26.2', 'high'],
            ['postfix', null, null, 'high'],
        ]))))->maintain();

        self::assertSame('unchanged', $status);
        self::assertCount(1, $this->sent);
        self::assertSame('GET', $this->sent[0]->getMethod());
    }

    public function testMaintainPatchesDetectedChangesAndKeepsForeignEntriesAndSeverity(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        \Modules_Uptimeify_Settings::setCveMissingProducts(['proftpd']);

        $status = $this->service(
            new Response(200, [], (string) json_encode($this->monitor([
                ['debian', '12', null, 'medium'],
                ['plesk', null, '18.0.73', 'high'],
                ['nginx', null, '1.26.1', 'critical'],
                ['proftpd', null, null, 'high'],
                ['php', '8.3', '8.3.14', 'high'],
            ]))),
            new Response(200, [], '{"publicId":"cve-1"}'),
        )->maintain();

        self::assertSame('updated', $status);
        self::assertSame('PATCH', $this->sent[1]->getMethod());
        self::assertSame('/api/cve-monitors/cve-1', $this->sent[1]->getUri()->getPath());
        self::assertSame([
            'products' => [
                ['productSlug' => 'debian', 'branch' => '12', 'minSeverity' => 'medium'],
                ['productSlug' => 'plesk', 'version' => '18.0.74', 'minSeverity' => 'high'],
                ['productSlug' => 'nginx', 'version' => '1.26.2', 'minSeverity' => 'critical'],
                ['productSlug' => 'postfix'],
                ['productSlug' => 'php', 'branch' => '8.3', 'version' => '8.3.14', 'minSeverity' => 'high'],
            ],
        ], json_decode((string) $this->sent[1]->getBody(), true));
    }

    public function testMaintainRemovesAMissingProductOnlyAfterTheSecondRunInARow(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        unset($this->inventory['components']['nginx']);

        self::assertSame('unchanged', $this->service($this->serverMonitor())->maintain());

        $status = $this->service($this->serverMonitor(), new Response(200, [], '{"publicId":"cve-1"}'))->maintain();

        self::assertSame('updated', $status);
        self::assertSame(['debian', 'plesk', 'postfix'], $this->patchedSlugs());
    }

    public function testMaintainStartsCountingAgainWhenTheProductWasBack(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        $complete = $this->inventory;
        $partial  = $complete;
        unset($partial['components']['nginx']);

        foreach ([$partial, $complete, $partial] as $this->inventory) {
            self::assertSame('unchanged', $this->service($this->serverMonitor())->maintain());
        }
    }

    public function testMaintainAppliesOtherChangesWhileAMissingProductIsKept(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        unset($this->inventory['components']['nginx']);
        $this->inventory['pleskVersion'] = '18.0.75';

        $status = $this->service($this->serverMonitor(), new Response(200, [], '{"publicId":"cve-1"}'))->maintain();

        self::assertSame('updated', $status);
        self::assertSame([
            ['productSlug' => 'debian', 'branch' => '12', 'minSeverity' => 'high'],
            ['productSlug' => 'plesk', 'version' => '18.0.75', 'minSeverity' => 'high'],
            ['productSlug' => 'postfix', 'minSeverity' => 'high'],
            ['productSlug' => 'nginx', 'version' => '1.26.2', 'minSeverity' => 'critical'],
        ], json_decode((string) $this->sent[1]->getBody(), true)['products']);
    }

    public function testConfirmedApplyRemovesAMissingProductAtOnce(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        unset($this->inventory['components']['nginx']);

        $status = $this->service($this->serverMonitor(), new Response(200, [], '{"publicId":"cve-1"}'))->maintain(true);

        self::assertSame('updated', $status);
        self::assertSame(['debian', 'plesk', 'postfix'], $this->patchedSlugs());
    }

    public function testANewMonitorDoesNotInheritMissingProducts(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-0');
        unset($this->inventory['components']['nginx']);
        $this->service($this->serverMonitor())->maintain();

        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');

        self::assertSame('unchanged', $this->service($this->serverMonitor())->maintain());
    }

    public function testMaintainForgetsAMonitorDeletedAtUptimeify(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');

        $status = $this->service(new Response(404, [], '{"statusCode":404,"data":{"code":"cveMonitorNotFound"}}'))->maintain();

        self::assertSame('gone', $status);
        self::assertSame('', \Modules_Uptimeify_Settings::getCveServerMonitorPublicId());
    }

    public function testMaintainSkipsWhenTheInventoryIsIncomplete(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        $this->inventory['components'] = [];

        self::assertSame('skipped', $this->service()->maintain());
        self::assertSame([], $this->sent);
    }

    public function testMaintainSkipsWithoutPleskVersion(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        $this->inventory['pleskVersion'] = null;

        self::assertSame('skipped', $this->service()->maintain());
        self::assertSame([], $this->sent);
    }

    public function testMaintainNeverSendsPaidUpgradeConsentFromTheScheduler(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        \Modules_Uptimeify_Settings::setPaidQuotaUpgradeAllowed(true);

        $this->service(
            new Response(200, [], (string) json_encode($this->monitor([['plesk', null, '18.0.73', 'high']]))),
            new Response(200, [], '{"publicId":"cve-1"}'),
        )->maintain();

        self::assertArrayNotHasKey('allowPaidQuotaUpgrade', json_decode((string) $this->sent[1]->getBody(), true));
    }

    public function testMaintainDoesNotTakeAnExtraSlotWithoutConfirmation(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        $current = [['plesk', null, '18.0.74', 'high']];
        foreach (['php', 'python', 'redis', 'openssl', 'openssh', 'sudo', 'haproxy', 'caddy', 'grafana'] as $slug) {
            $current[] = [$slug, null, null, 'high'];
        }

        $status = $this->service(new Response(200, [], (string) json_encode($this->monitor($current))))->maintain();

        self::assertSame('needsConfirmation', $status);
        self::assertCount(1, $this->sent);
        self::assertTrue(\Modules_Uptimeify_Settings::isCveConfirmationNeeded());
    }

    public function testConfirmedApplyMayTakeTheSlotAndSendsTheConsentSetting(): void
    {
        \Modules_Uptimeify_Settings::setCveServerMonitorPublicId('cve-1');
        \Modules_Uptimeify_Settings::setCveConfirmationNeeded(true);
        \Modules_Uptimeify_Settings::setPaidQuotaUpgradeAllowed(true);
        $current = [['plesk', null, '18.0.74', 'high']];
        foreach (['php', 'python', 'redis', 'openssl', 'openssh', 'sudo', 'haproxy', 'caddy', 'grafana'] as $slug) {
            $current[] = [$slug, null, null, 'high'];
        }

        $status = $this->service(
            new Response(200, [], (string) json_encode($this->monitor($current))),
            new Response(200, [], '{"publicId":"cve-1"}'),
        )->maintain(true);

        self::assertSame('updated', $status);
        self::assertCount(13, json_decode((string) $this->sent[1]->getBody(), true)['products']);
        self::assertTrue(json_decode((string) $this->sent[1]->getBody(), true)['allowPaidQuotaUpgrade']);
        self::assertFalse(\Modules_Uptimeify_Settings::isCveConfirmationNeeded());
    }

    public function testCreateNeedsAServerCustomer(): void
    {
        $this->expectException(\Modules_Uptimeify_Api_Exception_ApiException::class);
        $this->expectExceptionMessage('cve.noServerCustomer');

        $this->service()->createServerMonitor();
    }

    public function testCreateStoresTheNewMonitor(): void
    {
        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-hoster');

        $this->service(new Response(201, [], '{"publicId":"cve-new"}'))->createServerMonitor();

        self::assertSame('cve-new', \Modules_Uptimeify_Settings::getCveServerMonitorPublicId());
        $body = json_decode((string) $this->sent[0]->getBody(), true);
        self::assertSame('cust-hoster', $body['customerId']);
        self::assertStringStartsWith('Plesk ', $body['name']);
        self::assertSame(['productSlug' => 'debian', 'branch' => '12'], $body['products'][0]);
        self::assertArrayNotHasKey('allowDuplicate', $body);
    }

    public function testCreateDoesNotAdoptAnExistingMonitor(): void
    {
        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-hoster');

        try {
            $this->service(new Response(409, [], (string) json_encode([
                'statusCode' => 409,
                'data'       => ['code' => 'monitorAlreadyExists', 'existingPublicId' => 'cve-manual'],
            ])))->createServerMonitor();
            self::fail('Expected an ApiException');
        } catch (\Modules_Uptimeify_Api_Exception_ApiException $e) {
            self::assertSame('cve.alreadyCovered', $e->getMessage());
        }
        self::assertSame('', \Modules_Uptimeify_Settings::getCveServerMonitorPublicId());
        self::assertSame('cve-manual', \Modules_Uptimeify_Settings::getCveDuplicateOf());
    }

    public function testDuplicateWithoutExistingIdUsesTheMessageWithoutId(): void
    {
        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-hoster');

        try {
            $this->service(new Response(409, [], '{"statusCode":409,"data":{"code":"monitorAlreadyExists"}}'))->createServerMonitor();
            self::fail('Expected an ApiException');
        } catch (\Modules_Uptimeify_Api_Exception_ApiException $e) {
            self::assertSame('cve.alreadyCoveredNoId', $e->getMessage());
        }
        self::assertSame(\Modules_Uptimeify_Settings::CVE_DUPLICATE_UNKNOWN, \Modules_Uptimeify_Settings::getCveDuplicateOf());
    }

    public function testCreateAnywayRetriesWithAllowDuplicate(): void
    {
        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-hoster');
        \Modules_Uptimeify_Settings::setCveDuplicateOf('cve-manual');

        $this->service(new Response(201, [], '{"publicId":"cve-second"}'))->createServerMonitor(true);

        self::assertTrue(json_decode((string) $this->sent[0]->getBody(), true)['allowDuplicate']);
        self::assertSame('cve-second', \Modules_Uptimeify_Settings::getCveServerMonitorPublicId());
        self::assertSame('', \Modules_Uptimeify_Settings::getCveDuplicateOf());
    }

    public function testCatalogIsFetchedWhenTheCacheIsStale(): void
    {
        \pm_Settings::reset();

        $service = $this->service(new Response(200, [], (string) json_encode(['items' => [['slug' => 'plesk', 'branches' => [], 'supportsVersion' => true]], 'total' => 1])));

        self::assertSame([['productSlug' => 'plesk', 'version' => '18.0.74']], $service->suggestion()['products']);
        self::assertSame('/api/cve-products', $this->sent[0]->getUri()->getPath());
        self::assertNotNull(\Modules_Uptimeify_Settings::getCveCatalogCache());
    }

    /**
     * @param list<array{string, ?string, ?string, string}> $entries slug, branch, version, minSeverity
     * @return array<string, mixed>
     */
    private function monitor(array $entries): array
    {
        $products = [];
        foreach ($entries as $i => [$slug, $branch, $version, $severity]) {
            $products[] = ['id' => $i + 1, 'product' => ['slug' => $slug], 'branch' => $branch, 'version' => $version, 'minSeverity' => $severity];
        }
        return ['publicId' => 'cve-1', 'products' => $products, 'status' => 'active'];
    }

    private function serverMonitor(): Response
    {
        return new Response(200, [], (string) json_encode($this->monitor([
            ['debian', '12', null, 'high'],
            ['plesk', null, '18.0.74', 'high'],
            ['nginx', null, '1.26.2', 'critical'],
            ['postfix', null, null, 'high'],
        ])));
    }

    /** @return list<string> */
    private function patchedSlugs(): array
    {
        $request = $this->sent[count($this->sent) - 1];
        self::assertSame('PATCH', $request->getMethod());
        return array_column(json_decode((string) $request->getBody(), true)['products'], 'productSlug');
    }

    private function service(Response ...$responses): \Modules_Uptimeify_Sync_CveSyncService
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
            $this->sent[] = $request;
            return $request;
        }));
        $api = new \Modules_Uptimeify_Api_Client('wsm_test', new GuzzleClient(['handler' => $stack, 'http_errors' => false]));

        $inventory = $this->inventory;
        $reader    = new class ($inventory) extends \Modules_Uptimeify_Plesk_SoftwareInventory {
            /** @param array{osName:?string, osVersion:?string, pleskVersion:?string, components:array<string, string>} $data */
            public function __construct(private readonly array $data)
            {
            }

            public function read(): array
            {
                return $this->data;
            }
        };

        return new \Modules_Uptimeify_Sync_CveSyncService($api, $reader);
    }
}
