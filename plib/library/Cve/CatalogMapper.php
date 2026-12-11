<?php

/**
 * Pure mapping: Plesk software inventory -> product entries of a CVE monitor.
 *
 * Rules (concept table 2, owner decisions of 2026-12-11):
 *  - A product is only suggested when its slug is in the catalog (GET /api/cve-products).
 *  - `branch` only when the catalog offers it; a distribution without a matching branch is
 *    skipped with a hint, an application falls back to "all branches".
 *  - `version` only where Plesk builds the software itself (Plesk, sw-nginx, Roundcube,
 *    phpMyAdmin) and the catalog accepts versions. Distro packages (Apache, databases,
 *    mail, FTP, DNS) never get one: the distribution backports fixes without a version bump.
 *  - CloudLinux 8/9 is approximated by AlmaLinux 8/9 (no catalog entry exists).
 */

declare(strict_types=1);

class Modules_Uptimeify_Cve_CatalogMapper
{
    /** pm_ProductInfo OS name (lower case, no spaces) => catalog slug. */
    private const OS_SLUGS = [
        'debian'    => 'debian',
        'ubuntu'    => 'ubuntu',
        'almalinux' => 'almalinux',
        'rocky'     => 'rocky-linux',
        'rockylinux' => 'rocky-linux',
    ];

    /**
     * Server components in suggestion order: slug => [component name aliases, version allowed].
     * Component names are not documented by Plesk, hence several aliases each.
     */
    private const COMPONENTS = [
        'nginx'              => [['nginx', 'sw-nginx'], true],
        'apache-http-server' => [['apache', 'apache2', 'httpd'], false],
        'database'           => [['mysqlgroup', 'mariadb', 'mysql', 'mariadb-server', 'mysql-server'], false],
        'postfix'            => [['postfix'], false],
        'dovecot'            => [['dovecot'], false],
        'proftpd'            => [['proftpd'], false],
        'bind'               => [['bind', 'bind9', 'named'], false],
        'roundcube'          => [['roundcube'], true],
        'phpmyadmin'         => [['phpmyadmin'], true],
        'docker-engine'      => [['docker'], false],
    ];

    /** Installed software with no catalog entry: alias => name shown in the hint. */
    private const GAPS = [
        'qmail'        => 'qmail',
        'courier-imap' => 'Courier',
        'courier'      => 'Courier',
    ];

    /**
     * Every slug map() can produce. Entries of other products on the monitor were added by hand
     * and are left alone by the scheduler.
     *
     * @return list<string>
     */
    public static function managedSlugs(): array
    {
        $slugs = array_merge(array_values(self::OS_SLUGS), ['centos-stream', 'plesk', 'mariadb', 'mysql'], array_keys(self::COMPONENTS));
        return array_values(array_unique(array_diff($slugs, ['database'])));
    }

    /**
     * @param array{osName:?string, osVersion:?string, pleskVersion:?string, components:array<string, string>} $inventory
     * @param list<array<string, mixed>> $catalog Rows of GET /api/cve-products.
     * @return array{
     *     products: list<array{productSlug:string, branch?:string, version?:string}>,
     *     hints: list<array{code:string, subject:string}>
     * }
     */
    public static function map(array $inventory, array $catalog): array
    {
        $bySlug = [];
        foreach ($catalog as $row) {
            if (is_string($row['slug'] ?? null)) {
                $bySlug[$row['slug']] = $row;
            }
        }

        $products = [];
        $hints    = [];
        $add      = static function (string $slug, ?string $branch, ?string $version) use ($bySlug, &$products, &$hints): void {
            $entry = self::entry($bySlug[$slug] ?? null, $slug, $branch, $version);
            if ($entry === null) {
                $hints[] = ['code' => 'productNotInCatalog', 'subject' => $slug];
                return;
            }
            $products[$slug] ??= $entry;
        };

        $os = self::os($inventory['osName'] ?? null, $inventory['osVersion'] ?? null, $bySlug);
        if ($os['entry'] !== null) {
            $products[$os['entry']['productSlug']] = $os['entry'];
        }
        $hints = array_merge($hints, $os['hints']);

        $add('plesk', null, self::version($inventory['pleskVersion'] ?? null, 3));

        $components = [];
        foreach ($inventory['components'] ?? [] as $name => $version) {
            $components[strtolower((string) $name)] = (string) $version;
        }

        foreach (self::COMPONENTS as $slug => [$aliases, $versioned]) {
            foreach ($aliases as $alias) {
                $raw = $components[$alias] ?? null;
                if ($raw === null || !self::installed($raw)) {
                    continue;
                }
                $version = self::version($raw);
                if ($slug === 'database') {
                    self::addDatabase($version, $add);
                } else {
                    $add($slug, $slug === 'apache-http-server' ? self::branchOf($version, 2) : null, $versioned ? $version : null);
                }
                break;
            }
        }

        foreach (self::GAPS as $alias => $label) {
            if (isset($components[$alias]) && self::installed($components[$alias])) {
                $hints[] = ['code' => 'componentNotInCatalog', 'subject' => $label];
            }
        }

        return ['products' => array_values($products), 'hints' => array_values(array_unique($hints, SORT_REGULAR))];
    }

    /**
     * MariaDB is 10.x and later, MySQL 5.x/8.x/9.x; Plesk reports both under one component.
     *
     * @param callable(string, ?string, ?string): void $add
     */
    private static function addDatabase(?string $version, callable $add): void
    {
        $major = $version === null ? 0 : (int) $version;
        $add($major >= 10 ? 'mariadb' : 'mysql', self::branchOf($version, 2), null);
    }

    /**
     * @param array<string, array<string, mixed>> $bySlug
     * @return array{entry: array{productSlug:string, branch?:string}|null, hints: list<array{code:string, subject:string}>}
     */
    private static function os(?string $name, ?string $version, array $bySlug): array
    {
        if ($name === null || trim($name) === '') {
            return ['entry' => null, 'hints' => []];
        }

        $key     = strtolower(str_replace(' ', '', $name));
        $numeric = self::version($version);
        $major   = self::branchOf($numeric, 1);
        $subject = trim($name . ' ' . ($key === 'ubuntu' ? self::branchOf($numeric, 2) : $major));
        $missing = ['entry' => null, 'hints' => [['code' => 'osNotInCatalog', 'subject' => $subject]]];

        $hints = [];
        if ($key === 'cloudlinux' && in_array($major, ['8', '9'], true)) {
            $slug    = 'almalinux';
            $hints[] = ['code' => 'cloudLinuxApprox', 'subject' => $subject];
        } elseif ($key === 'centos' && (int) $major >= 9) {
            $slug = 'centos-stream';
        } else {
            $slug = self::OS_SLUGS[$key] ?? null;
        }

        $branch = $key === 'ubuntu' ? self::branchOf($numeric, 2) : $major;
        if ($slug === null || $branch === null || !in_array($branch, self::branchKeys($bySlug[$slug] ?? null), true)) {
            return $missing;
        }

        return ['entry' => ['productSlug' => $slug, 'branch' => $branch], 'hints' => $hints];
    }

    /**
     * @param array<string, mixed>|null $product Catalog row.
     * @return array{productSlug:string, branch?:string, version?:string}|null
     */
    private static function entry(?array $product, string $slug, ?string $branch, ?string $version): ?array
    {
        if ($product === null) {
            return null;
        }

        $entry = ['productSlug' => $slug];
        if ($branch !== null && in_array($branch, self::branchKeys($product), true)) {
            $entry['branch'] = $branch;
        }
        $versionOk = $version !== null
            && ($product['supportsVersion'] ?? false) === true
            && (!isset($entry['branch']) || str_starts_with($version, $entry['branch'] . '.'));
        if ($versionOk) {
            $entry['version'] = $version;
        }
        return $entry;
    }

    /**
     * @param array<string, mixed>|null $product
     * @return list<string>
     */
    private static function branchKeys(?array $product): array
    {
        $keys = [];
        foreach ((array) ($product['branches'] ?? []) as $branch) {
            if (is_array($branch) && is_string($branch['key'] ?? null)) {
                $keys[] = $branch['key'];
            }
        }
        return $keys;
    }

    private static function installed(string $raw): bool
    {
        return trim($raw) !== '' && stripos($raw, 'not installed') === false;
    }

    /**
     * Leading dotted number of a package version: "1:10.11.6-0+deb12u1" -> "10.11.6".
     * Null when the string does not start with one (after an optional epoch).
     */
    private static function version(?string $raw, int $maxParts = 0): ?string
    {
        if ($raw === null || preg_match('/^\s*(?:\d+:)?(\d+(?:\.\d+)*)/', $raw, $m) !== 1) {
            return null;
        }
        $parts = explode('.', $m[1]);
        return implode('.', $maxParts > 0 ? array_slice($parts, 0, $maxParts) : $parts);
    }

    private static function branchOf(?string $version, int $parts): ?string
    {
        if ($version === null) {
            return null;
        }
        $split = explode('.', $version);
        return count($split) >= $parts ? implode('.', array_slice($split, 0, $parts)) : null;
    }
}
