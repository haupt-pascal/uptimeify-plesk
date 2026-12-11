<?php

/**
 * The server CVE monitor (OS, Plesk, web/mail/DB/FTP/DNS components, Roundcube, phpMyAdmin).
 *
 *  - suggestion(): what would be watched, with hints and a quota preview. Read-only.
 *  - createServerMonitor(): creates it for the configured server customer, only after the
 *    admin confirmed in the CVE tab. Never adopts or duplicates an existing monitor.
 *  - maintain(): run by the scheduler. Only touches the monitor id stored in Settings and only
 *    the products the extension detects itself (CatalogMapper::managedSlugs()); entries added by
 *    hand and their minSeverity are kept. Never creates a monitor.
 */

declare(strict_types=1);

class Modules_Uptimeify_Sync_CveSyncService
{
    private const CATALOG_TTL = 86400;

    /** @var list<array<string, mixed>>|null */
    private ?array $catalog = null;

    public function __construct(
        private readonly Modules_Uptimeify_Api_Client $api,
        private readonly Modules_Uptimeify_Plesk_SoftwareInventory $inventory,
    ) {
    }

    public static function create(): self
    {
        return new self(Modules_Uptimeify_Api_Client::fromSettings(), new Modules_Uptimeify_Plesk_SoftwareInventory());
    }

    public static function monitorName(): string
    {
        return 'Plesk ' . Modules_Uptimeify_Sync_DomainSyncService::serverHostname();
    }

    /**
     * @return array{
     *     products: list<array<string, string>>,
     *     hints: list<array{code:string, subject:string}>,
     *     monitorPublicId: string,
     *     current: list<array<string, string>>|null,
     *     next: list<array<string, string>>,
     *     changed: bool
     * }
     */
    public function suggestion(): array
    {
        $mapped    = Modules_Uptimeify_Cve_CatalogMapper::map($this->inventory->read(), $this->catalog());
        $monitorId = Modules_Uptimeify_Settings::getCveServerMonitorPublicId();
        $current   = null;
        $next      = $mapped['products'];

        if ($monitorId !== '') {
            $current = $this->currentProducts($monitorId);
            if ($current === null) {
                $monitorId = '';
            } else {
                $next = self::merge($current, $mapped['products']);
            }
        }

        return [
            'products'        => $mapped['products'],
            'hints'           => $mapped['hints'],
            'monitorPublicId' => $monitorId,
            'current'         => $current,
            'next'            => $next,
            'changed'         => $current === null || !self::sameProducts($current, $next),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function quotaPreview(int $productCount, string $monitorPublicId): array
    {
        return $this->api->cveQuotaPreview(max(1, $productCount), $monitorPublicId !== '' ? $monitorPublicId : null);
    }

    /**
     * @throws Modules_Uptimeify_Api_Exception_ApiException
     */
    public function createServerMonitor(): string
    {
        $customer = Modules_Uptimeify_Settings::getCveServerCustomerPublicId();
        if ($customer === '') {
            throw new Modules_Uptimeify_Api_Exception_ApiException(pm_Locale::lmsg('cve.noServerCustomer'));
        }

        $products = Modules_Uptimeify_Cve_CatalogMapper::map($this->inventory->read(), $this->catalog())['products'];
        if ($products === []) {
            throw new Modules_Uptimeify_Api_Exception_ApiException(pm_Locale::lmsg('cve.nothingDetected'));
        }

        try {
            $monitor = $this->api->createCveMonitor($customer, self::monitorName(), $products, Modules_Uptimeify_Settings::isPaidQuotaUpgradeAllowed());
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            if ($e->apiCode !== 'monitorAlreadyExists') {
                throw $e;
            }
            $existing = is_scalar($e->apiData['existingPublicId'] ?? null) ? (string) $e->apiData['existingPublicId'] : '';
            throw new Modules_Uptimeify_Api_Exception_ApiException(pm_Locale::lmsg('cve.alreadyCovered', ['monitor' => $existing]), 409, $e);
        }

        $publicId = (string) ($monitor['publicId'] ?? '');
        Modules_Uptimeify_Settings::setCveServerMonitorPublicId($publicId);
        return $publicId;
    }

    /**
     * Bring the stored monitor's products in line with what is detected now.
     *
     * @return string none (no monitor created yet) | skipped (inventory incomplete) | gone (deleted
     *                at uptimeify, id forgotten) | unchanged | updated
     *
     * @throws Modules_Uptimeify_Api_Exception_ApiException
     */
    public function maintain(): string
    {
        $monitorId = Modules_Uptimeify_Settings::getCveServerMonitorPublicId();
        if ($monitorId === '') {
            return 'none';
        }

        $inventory = $this->inventory->read();
        if ($inventory['osName'] === null || $inventory['components'] === []) {
            return 'skipped';
        }
        $detected = Modules_Uptimeify_Cve_CatalogMapper::map($inventory, $this->catalog())['products'];

        $current = $this->currentProducts($monitorId);
        if ($current === null) {
            return 'gone';
        }

        $next = self::merge($current, $detected);
        if ($detected === [] || self::sameProducts($current, $next)) {
            return 'unchanged';
        }

        $this->api->updateCveMonitorProducts($monitorId, $next, Modules_Uptimeify_Settings::isPaidQuotaUpgradeAllowed());
        return 'updated';
    }

    /**
     * New product list: the detected products (with the minSeverity of the entry they replace),
     * then every entry of a product the extension does not manage, unchanged.
     *
     * @param list<array<string, string>> $current
     * @param list<array<string, string>> $detected
     * @return list<array<string, string>>
     */
    public static function merge(array $current, array $detected): array
    {
        $severity = [];
        $foreign  = [];
        $managed  = array_flip(Modules_Uptimeify_Cve_CatalogMapper::managedSlugs());
        foreach ($current as $entry) {
            if (!isset($managed[$entry['productSlug']])) {
                $foreign[] = $entry;
                continue;
            }
            if (isset($entry['minSeverity'])) {
                $severity[$entry['productSlug'] . '|' . ($entry['branch'] ?? '')] = $entry['minSeverity'];
            }
        }

        $next = [];
        foreach ($detected as $entry) {
            $key = $entry['productSlug'] . '|' . ($entry['branch'] ?? '');
            if (isset($severity[$key])) {
                $entry['minSeverity'] = $severity[$key];
            }
            $next[] = $entry;
        }
        return array_merge($next, $foreign);
    }

    /**
     * Same product, branch and version on both sides (minSeverity is kept by merge()).
     *
     * @param list<array<string, string>> $a
     * @param list<array<string, string>> $b
     */
    public static function sameProducts(array $a, array $b): bool
    {
        $key = static fn (array $e): string => $e['productSlug'] . '|' . ($e['branch'] ?? '') . '|' . ($e['version'] ?? '');
        $ka  = array_map($key, $a);
        $kb  = array_map($key, $b);
        sort($ka);
        sort($kb);
        return $ka === $kb;
    }

    /**
     * Entries of the stored monitor in request form, or null when it no longer exists (the id is
     * then forgotten so a new one can be created).
     *
     * @return list<array<string, string>>|null
     */
    private function currentProducts(string $monitorId): ?array
    {
        try {
            $monitor = $this->api->getCveMonitor($monitorId);
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            Modules_Uptimeify_Settings::setCveServerMonitorPublicId('');
            return null;
        }

        $entries = [];
        foreach ((array) ($monitor['products'] ?? []) as $row) {
            $slug = is_array($row) && is_array($row['product'] ?? null) ? ($row['product']['slug'] ?? null) : null;
            if (!is_string($slug) || $slug === '') {
                continue;
            }
            $entry = ['productSlug' => $slug];
            foreach (['branch', 'version', 'minSeverity'] as $field) {
                if (is_string($row[$field] ?? null) && $row[$field] !== '') {
                    $entry[$field] = $row[$field];
                }
            }
            $entries[] = $entry;
        }
        return $entries;
    }

    /**
     * The product catalog, cached for a day in Settings. A failed refresh falls back to a stale cache.
     *
     * @return list<array<string, mixed>>
     */
    private function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        $cache = Modules_Uptimeify_Settings::getCveCatalogCache();
        if ($cache !== null && $cache['items'] !== [] && time() - $cache['at'] < self::CATALOG_TTL) {
            return $this->catalog = $cache['items'];
        }

        try {
            $items = $this->api->listCveProducts();
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            if ($cache === null || $cache['items'] === []) {
                throw $e;
            }
            return $this->catalog = $cache['items'];
        }

        Modules_Uptimeify_Settings::setCveCatalogCache($items, time());
        return $this->catalog = $items;
    }
}
