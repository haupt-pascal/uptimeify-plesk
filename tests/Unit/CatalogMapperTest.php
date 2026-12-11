<?php

declare(strict_types=1);

namespace Uptimeify\Tests\Unit;

use Modules_Uptimeify_Cve_CatalogMapper as Mapper;
use Modules_Uptimeify_Plesk_SoftwareInventory as Inventory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Plesk software inventory -> CVE monitor products. Versions only where Plesk builds the
 * software itself (Plesk, sw-nginx, Roundcube, phpMyAdmin), never for distro packages.
 * Catalog: tests/fixtures/cve-products.json (see tests/fixtures/README.md).
 */
class CatalogMapperTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function catalog(): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/cve-products.json'), true);
        return $data['items'];
    }

    /**
     * @param array<string, string> $components
     * @return array{osName:?string, osVersion:?string, pleskVersion:?string, components:array<string, string>}
     */
    private static function inventory(?string $osName, ?string $osVersion, array $components = [], ?string $plesk = '18.0.74'): array
    {
        return ['osName' => $osName, 'osVersion' => $osVersion, 'pleskVersion' => $plesk, 'components' => $components];
    }

    public function testDebianServerFromDocumentedComponentsFixture(): void
    {
        $xml        = (string) file_get_contents(__DIR__ . '/../fixtures/plesk/server-get-components.xml');
        $components = Inventory::parseComponents($xml);

        $result = Mapper::map(self::inventory('Debian', '12.8', $components), self::catalog());

        self::assertSame([
            ['productSlug' => 'debian', 'branch' => '12'],
            ['productSlug' => 'plesk', 'version' => '18.0.74'],
            ['productSlug' => 'nginx', 'version' => '1.26.2'],
            ['productSlug' => 'apache-http-server', 'branch' => '2.4'],
            ['productSlug' => 'mariadb', 'branch' => '10.11'],
            ['productSlug' => 'postfix'],
            ['productSlug' => 'dovecot'],
            ['productSlug' => 'proftpd'],
            ['productSlug' => 'bind'],
            ['productSlug' => 'roundcube', 'version' => '1.6.9'],
            ['productSlug' => 'phpmyadmin', 'version' => '5.2.1'],
        ], $result['products']);
        self::assertSame([], $result['hints']);
    }

    /**
     * @return iterable<string, array{string, string, list<array<string, string>>, list<array{code:string, subject:string}>}>
     */
    public static function operatingSystems(): iterable
    {
        yield 'debian 11' => ['Debian', '11', [['productSlug' => 'debian', 'branch' => '11']], []];
        yield 'ubuntu 22.04' => ['Ubuntu', '22.04', [['productSlug' => 'ubuntu', 'branch' => '22.04']], []];
        yield 'ubuntu 24.04.1' => ['Ubuntu', '24.04.1', [['productSlug' => 'ubuntu', 'branch' => '24.04']], []];
        yield 'ubuntu 20.04 not in catalog' => ['Ubuntu', '20.04', [], [['code' => 'osNotInCatalog', 'subject' => 'Ubuntu 20.04']]];
        yield 'almalinux 8.10' => ['AlmaLinux', '8.10', [['productSlug' => 'almalinux', 'branch' => '8']], []];
        yield 'rocky 9.3' => ['Rocky', '9.3', [['productSlug' => 'rocky-linux', 'branch' => '9']], []];
        yield 'cloudlinux 9 as almalinux' => ['CloudLinux', '9.4', [['productSlug' => 'almalinux', 'branch' => '9']], [['code' => 'cloudLinuxApprox', 'subject' => 'CloudLinux 9']]];
        yield 'cloudlinux 8 as almalinux' => ['CloudLinux', '8', [['productSlug' => 'almalinux', 'branch' => '8']], [['code' => 'cloudLinuxApprox', 'subject' => 'CloudLinux 8']]];
        yield 'cloudlinux 7 not covered' => ['CloudLinux', '7.9', [], [['code' => 'osNotInCatalog', 'subject' => 'CloudLinux 7']]];
        yield 'centos 7' => ['CentOS', '7.9', [], [['code' => 'osNotInCatalog', 'subject' => 'CentOS 7']]];
        yield 'centos stream 9' => ['CentOS', '9', [['productSlug' => 'centos-stream', 'branch' => '9']], []];
        yield 'rhel' => ['RedHat', '9.4', [], [['code' => 'osNotInCatalog', 'subject' => 'RedHat 9']]];
        yield 'debian 14 not yet in catalog' => ['Debian', '14', [], [['code' => 'osNotInCatalog', 'subject' => 'Debian 14']]];
        yield 'windows' => ['Microsoft Windows', '10.0', [], [['code' => 'osNotInCatalog', 'subject' => 'Microsoft Windows 10']]];
    }

    /**
     * @param list<array<string, string>> $products
     * @param list<array{code:string, subject:string}> $hints
     */
    #[DataProvider('operatingSystems')]
    public function testOperatingSystem(string $name, string $version, array $products, array $hints): void
    {
        $result = Mapper::map(self::inventory($name, $version, [], null), self::catalog());

        self::assertSame($products, array_values(array_filter($result['products'], static fn (array $p): bool => $p['productSlug'] !== 'plesk')));
        self::assertSame($hints, $result['hints']);
    }

    public function testUnknownOsIsSkippedWithoutHint(): void
    {
        $result = Mapper::map(self::inventory(null, null, [], null), self::catalog());

        self::assertSame([['productSlug' => 'plesk']], $result['products']);
        self::assertSame([], $result['hints']);
    }

    public function testMysqlBranchAndMariadbBranchOutsideCatalog(): void
    {
        $mysql = Mapper::map(self::inventory('Debian', '12', ['mysql' => '8.0.36-0ubuntu0.22.04.1']), self::catalog());
        self::assertContains(['productSlug' => 'mysql', 'branch' => '8.0'], $mysql['products']);

        $maria = Mapper::map(self::inventory('Debian', '11', ['mariadb' => '10.5.26-0+deb11u2']), self::catalog());
        self::assertContains(['productSlug' => 'mariadb'], $maria['products']);
    }

    public function testDistroPackagesNeverCarryAVersion(): void
    {
        $result = Mapper::map(self::inventory('Debian', '12', [
            'apache'  => '2.4.62-1~deb12u2',
            'postfix' => '3.7.11-0+deb12u1',
            'bind'    => '1:9.18.33-1~deb12u2',
        ]), self::catalog());

        foreach ($result['products'] as $product) {
            if ($product['productSlug'] !== 'plesk') {
                self::assertArrayNotHasKey('version', $product, $product['productSlug']);
            }
        }
    }

    public function testQmailAndCourierAreReportedAsGaps(): void
    {
        $result = Mapper::map(self::inventory('Debian', '12', [
            'qmail'        => '1.03-50.debian12',
            'courier-imap' => '5.2.10-1',
        ]), self::catalog());

        self::assertSame([
            ['code' => 'componentNotInCatalog', 'subject' => 'qmail'],
            ['code' => 'componentNotInCatalog', 'subject' => 'Courier'],
        ], $result['hints']);
    }

    public function testNotInstalledAndUnparseableVersions(): void
    {
        $result = Mapper::map(self::inventory('Debian', '12', [
            'nginx'     => 'not installed',
            'roundcube' => 'unknown',
            'apache'    => '2.2.34',
        ], 'Plesk Obsidian'), self::catalog());

        self::assertSame([
            ['productSlug' => 'debian', 'branch' => '12'],
            ['productSlug' => 'plesk'],
            ['productSlug' => 'apache-http-server'],
            ['productSlug' => 'roundcube'],
        ], $result['products']);
    }

    public function testPleskVersionIsCutToThreeParts(): void
    {
        $result = Mapper::map(self::inventory(null, null, [], '18.0.74.2'), self::catalog());

        self::assertSame([['productSlug' => 'plesk', 'version' => '18.0.74']], $result['products']);
    }

    public function testProductMissingFromCatalogIsSkippedWithHint(): void
    {
        $catalog = array_values(array_filter(self::catalog(), static fn (array $p): bool => $p['slug'] !== 'nginx'));

        $result = Mapper::map(self::inventory('Debian', '12', ['nginx' => '1.26.2']), $catalog);

        self::assertNotContains('nginx', array_column($result['products'], 'productSlug'));
        self::assertSame([['code' => 'productNotInCatalog', 'subject' => 'nginx']], $result['hints']);
    }

    public function testVersionIsDroppedWhenTheCatalogSaysTheProductTakesNone(): void
    {
        $catalog = array_map(static function (array $p): array {
            if ($p['slug'] === 'nginx') {
                $p['supportsVersion'] = false;
            }
            return $p;
        }, self::catalog());

        $result = Mapper::map(self::inventory(null, null, ['nginx' => '1.26.2'], null), $catalog);

        self::assertContains(['productSlug' => 'nginx'], $result['products']);
    }

    public function testEachProductOnlyOnce(): void
    {
        $result = Mapper::map(self::inventory(null, null, [
            'nginx'    => '1.26.2',
            'sw-nginx' => '1.26.2',
        ], null), self::catalog());

        self::assertSame([['productSlug' => 'plesk'], ['productSlug' => 'nginx', 'version' => '1.26.2']], $result['products']);
    }

    public function testErrorResultYieldsNoComponents(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../fixtures/plesk/server-get-components-error.xml');

        self::assertSame([], Inventory::parseComponents($xml));
        self::assertSame([], Inventory::parseComponents('<not xml'));
        self::assertSame([], Inventory::parseComponents(''));
    }

    public function testParseComponentsSkipsNamelessEntries(): void
    {
        $xml        = (string) file_get_contents(__DIR__ . '/../fixtures/plesk/server-get-components.xml');
        $components = Inventory::parseComponents($xml);

        self::assertSame('1.26.2-1.debian12.250115.1', $components['nginx']);
        self::assertArrayNotHasKey('', $components);
        self::assertCount(12, $components);
    }
}
