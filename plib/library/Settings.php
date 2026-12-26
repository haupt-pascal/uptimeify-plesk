<?php

/**
 * Persistent extension settings (admin-level, stored via pm_Settings).
 *
 * Holds the uptimeify organization API token, the resolved organization id,
 * sync defaults and the local domain -> remote monitor mapping.
 */

declare(strict_types=1);

class Modules_Uptimeify_Settings
{
    public const KEY_API_TOKEN       = 'apiToken';
    public const KEY_ORG_ID          = 'organizationId';
    public const KEY_ORG_NAME        = 'organizationName';
    public const KEY_VALIDATED       = 'connectionValidated';
    public const KEY_AUTO_SYNC       = 'autoSyncEnabled';
    public const KEY_AUTO_CREATE     = 'autoCreateNewDomains';
    public const KEY_DEFAULT_CUSTOMER = 'defaultCustomerPublicId';
    public const KEY_DEFAULT_PACKAGE = 'defaultPackageType';
    public const KEY_CHECK_INTERVAL  = 'defaultCheckInterval';
    public const KEY_MONITORING_TYPE = 'defaultMonitoringType';
    public const KEY_DNSBL_ENABLED   = 'dnsblEnabled';
    public const KEY_ALLOW_PAID_QUOTA = 'allowPaidQuotaUpgrade';
    public const KEY_MAPPING         = 'domainMapping';
    public const KEY_CLIENT_MAP      = 'clientCustomerMap';
    public const KEY_IGNORED         = 'ignoredDomains';
    public const KEY_FILTER_MODE     = 'filterMode';
    public const KEY_CUSTOMER_FILTER = 'customerFilter';
    public const KEY_STATUS_DOWN     = 'statusDown';
    public const KEY_STATUS_TOTAL    = 'statusTotal';
    public const KEY_STATUS_INCIDENTS = 'statusIncidents';
    public const KEY_SERVER_TOTAL     = 'serverTotal';
    public const KEY_SERVER_MONITORED = 'serverMonitored';
    public const KEY_SERVER_ATTENTION = 'serverAttention';
    public const KEY_SERVER_INCIDENTS = 'serverIncidents';
    public const KEY_BRAND_NAME      = 'brandName';
    public const KEY_AUTO_CREATE_CUSTOMERS = 'autoCreateCustomers';
    public const KEY_SYNC_INTERVAL   = 'syncInterval';
    public const KEY_CVE_CUSTOMER    = 'cveServerCustomerPublicId';
    public const KEY_CVE_MONITOR     = 'cveServerMonitorPublicId';
    public const KEY_CVE_CATALOG     = 'cveCatalogCache';
    public const KEY_CVE_DUPLICATE   = 'cveDuplicateOf';
    public const KEY_CVE_CONFIRM     = 'cveConfirmationNeeded';
    public const KEY_CVE_MISSING     = 'cveMissingProducts';

    /** Settings form value of KEY_CVE_CUSTOMER that asks to create a new "Plesk <hostname>" customer. */
    public const CVE_CUSTOMER_NEW = '__new__';

    /** KEY_CVE_DUPLICATE value after a 409 that did not name the existing monitor. */
    public const CVE_DUPLICATE_UNKNOWN = '?';

    /** Allowed scheduled-sync frequencies (UI value => cron schedule). */
    public const SYNC_INTERVALS = ['every_15_min', 'every_30_min', 'hourly', 'daily'];

    public static function getApiToken(): string
    {
        return (string) pm_Settings::get(self::KEY_API_TOKEN, '');
    }

    public static function hasApiToken(): bool
    {
        return self::getApiToken() !== '';
    }

    public static function setApiToken(string $token): void
    {
        pm_Settings::set(self::KEY_API_TOKEN, trim($token));
        // A new/changed token must be re-validated before it counts as connected.
        self::setValidated(false);
    }

    /**
     * Whether the stored token has been successfully validated against the API.
     * This is the source of truth for "connected" — the organization id is not
     * required (it is derived from the token by the API).
     */
    public static function isValidated(): bool
    {
        return (bool) pm_Settings::get(self::KEY_VALIDATED, false);
    }

    public static function setValidated(bool $validated): void
    {
        pm_Settings::set(self::KEY_VALIDATED, $validated ? '1' : '');
    }

    public static function getOrganizationId(): ?int
    {
        $value = pm_Settings::get(self::KEY_ORG_ID, '');
        return $value === '' ? null : (int) $value;
    }

    public static function setOrganization(int $id, string $name): void
    {
        pm_Settings::set(self::KEY_ORG_ID, (string) $id);
        pm_Settings::set(self::KEY_ORG_NAME, $name);
    }

    public static function getOrganizationName(): string
    {
        return (string) pm_Settings::get(self::KEY_ORG_NAME, '');
    }

    public static function isAutoSyncEnabled(): bool
    {
        return (bool) pm_Settings::get(self::KEY_AUTO_SYNC, false);
    }

    public static function setAutoSyncEnabled(bool $enabled): void
    {
        pm_Settings::set(self::KEY_AUTO_SYNC, $enabled ? '1' : '');
    }

    public static function getSyncInterval(): string
    {
        $value = (string) pm_Settings::get(self::KEY_SYNC_INTERVAL, 'hourly');
        return in_array($value, self::SYNC_INTERVALS, true) ? $value : 'hourly';
    }

    public static function setSyncInterval(string $interval): void
    {
        pm_Settings::set(self::KEY_SYNC_INTERVAL, in_array($interval, self::SYNC_INTERVALS, true) ? $interval : 'hourly');
    }

    public static function isAutoCreateEnabled(): bool
    {
        return (bool) pm_Settings::get(self::KEY_AUTO_CREATE, false);
    }

    public static function setAutoCreateEnabled(bool $enabled): void
    {
        pm_Settings::set(self::KEY_AUTO_CREATE, $enabled ? '1' : '');
    }

    public static function getDefaultCustomerPublicId(): string
    {
        return (string) pm_Settings::get(self::KEY_DEFAULT_CUSTOMER, '');
    }

    public static function setDefaultCustomerPublicId(string $publicId): void
    {
        pm_Settings::set(self::KEY_DEFAULT_CUSTOMER, $publicId);
    }

    public static function getDefaultPackageType(): string
    {
        return (string) pm_Settings::get(self::KEY_DEFAULT_PACKAGE, '');
    }

    public static function setDefaultPackageType(string $packageType): void
    {
        pm_Settings::set(self::KEY_DEFAULT_PACKAGE, $packageType);
    }

    public static function getDefaultCheckInterval(): int
    {
        return (int) pm_Settings::get(self::KEY_CHECK_INTERVAL, 5);
    }

    public static function setDefaultCheckInterval(int $minutes): void
    {
        pm_Settings::set(self::KEY_CHECK_INTERVAL, (string) max(1, min(60, $minutes)));
    }

    public static function getDefaultMonitoringType(): string
    {
        // Up to 1.9.5 the settings form stored "http status" / "ssl check"; the API only
        // knows http_status / ssl_check and answers 400 to the spelling with a space.
        return str_replace(' ', '_', (string) pm_Settings::get(self::KEY_MONITORING_TYPE, 'combined'));
    }

    public static function setDefaultMonitoringType(string $type): void
    {
        pm_Settings::set(self::KEY_MONITORING_TYPE, $type);
    }

    public static function isDnsblEnabled(): bool
    {
        return (bool) pm_Settings::get(self::KEY_DNSBL_ENABLED, false);
    }

    public static function setDnsblEnabled(bool $enabled): void
    {
        pm_Settings::set(self::KEY_DNSBL_ENABLED, $enabled ? '1' : '');
    }

    /**
     * Consent to a paid quota upgrade. Raises the bill, so it is off until an admin ticks it.
     */
    public static function isPaidQuotaUpgradeAllowed(): bool
    {
        return (bool) pm_Settings::get(self::KEY_ALLOW_PAID_QUOTA, false);
    }

    public static function setPaidQuotaUpgradeAllowed(bool $allowed): void
    {
        pm_Settings::set(self::KEY_ALLOW_PAID_QUOTA, $allowed ? '1' : '');
    }

    /**
     * Domain mapping: domainName => ['websitePublicId' => ..., 'customerPublicId' => ..., 'packageType' => ...].
     *
     * @return array<string, array{websitePublicId:string, customerPublicId:string, packageType:string}>
     */
    public static function getMapping(): array
    {
        $raw = (string) pm_Settings::get(self::KEY_MAPPING, '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{websitePublicId:string, customerPublicId:string, packageType:string}|null
     */
    public static function getMappingFor(string $domain): ?array
    {
        return self::getMapping()[$domain] ?? null;
    }

    public static function setMappingFor(string $domain, string $websitePublicId, string $customerPublicId, string $packageType): void
    {
        $mapping = self::getMapping();
        $mapping[$domain] = [
            'websitePublicId'  => $websitePublicId,
            'customerPublicId' => $customerPublicId,
            'packageType'      => $packageType,
        ];
        self::saveMapping($mapping);
    }

    public static function removeMappingFor(string $domain): void
    {
        $mapping = self::getMapping();
        unset($mapping[$domain]);
        self::saveMapping($mapping);
    }

    /**
     * @param array<string, array<string, string>> $mapping
     */
    private static function saveMapping(array $mapping): void
    {
        pm_Settings::set(self::KEY_MAPPING, json_encode($mapping, JSON_THROW_ON_ERROR));
    }

    public static function isAutoCreateCustomersEnabled(): bool
    {
        // Default ON: mirroring the Plesk customer base is the core value.
        return (bool) pm_Settings::get(self::KEY_AUTO_CREATE_CUSTOMERS, '1');
    }

    public static function setAutoCreateCustomersEnabled(bool $enabled): void
    {
        pm_Settings::set(self::KEY_AUTO_CREATE_CUSTOMERS, $enabled ? '1' : '0');
    }

    /**
     * Plesk client id -> uptimeify customer public id (1:1 mirror).
     *
     * @return array<string, string>
     */
    public static function getClientMap(): array
    {
        $raw = (string) pm_Settings::get(self::KEY_CLIENT_MAP, '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function getCustomerForClient(int $clientId): ?string
    {
        $value = self::getClientMap()[(string) $clientId] ?? null;
        return ($value === null || $value === '') ? null : (string) $value;
    }

    public static function setCustomerForClient(int $clientId, string $customerPublicId): void
    {
        $map = self::getClientMap();
        $map[(string) $clientId] = $customerPublicId;
        pm_Settings::set(self::KEY_CLIENT_MAP, json_encode($map, JSON_THROW_ON_ERROR));
    }

    /**
     * Domains the admin has chosen to exclude from sync.
     *
     * @return array<string, bool>
     */
    public static function getIgnoredSet(): array
    {
        $raw = (string) pm_Settings::get(self::KEY_IGNORED, '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $set = [];
        foreach ($decoded as $domain) {
            if (is_string($domain) && $domain !== '') {
                $set[$domain] = true;
            }
        }
        return $set;
    }

    public static function isIgnored(string $domain): bool
    {
        return isset(self::getIgnoredSet()[$domain]);
    }

    public static function addIgnored(string $domain): void
    {
        $set = self::getIgnoredSet();
        $set[$domain] = true;
        self::saveIgnored($set);
    }

    public static function removeIgnored(string $domain): void
    {
        $set = self::getIgnoredSet();
        unset($set[$domain]);
        self::saveIgnored($set);
    }

    /**
     * @param array<string, bool> $set
     */
    private static function saveIgnored(array $set): void
    {
        pm_Settings::set(self::KEY_IGNORED, json_encode(array_keys($set), JSON_THROW_ON_ERROR));
    }

    /**
     * Sync filter mode: 'blacklist' (sync all except excluded) or 'whitelist'
     * (sync only included).
     */
    public static function getFilterMode(): string
    {
        return pm_Settings::get(self::KEY_FILTER_MODE, 'blacklist') === 'whitelist' ? 'whitelist' : 'blacklist';
    }

    public static function setFilterMode(string $mode): void
    {
        pm_Settings::set(self::KEY_FILTER_MODE, $mode === 'whitelist' ? 'whitelist' : 'blacklist');
    }

    /**
     * Per Plesk client filter state: clientId => 'sync' (always) | 'skip' (never).
     * A missing entry means "default" (follow the mode).
     *
     * @return array<int|string, string>
     */
    public static function getCustomerFilter(): array
    {
        $raw = (string) pm_Settings::get(self::KEY_CUSTOMER_FILTER, '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $clientId => $state) {
            if (is_string($state) && ($state === 'sync' || $state === 'skip')) {
                $out[(string) $clientId] = $state;
            }
        }
        return $out;
    }

    public static function getCustomerState(int $clientId): string
    {
        return self::getCustomerFilter()[(string) $clientId] ?? 'default';
    }

    /**
     * Cached monitoring status for the home-page widget (updated on dashboard
     * load and scheduled sync, so the widget never makes a blocking API call):
     * monitors needing attention, total monitors and open incidents.
     */
    public static function setStatus(int $down, int $total, int $incidents = 0): void
    {
        pm_Settings::set(self::KEY_STATUS_DOWN, (string) $down);
        pm_Settings::set(self::KEY_STATUS_TOTAL, (string) $total);
        pm_Settings::set(self::KEY_STATUS_INCIDENTS, (string) $incidents);
    }

    public static function getStatusDown(): int
    {
        return (int) pm_Settings::get(self::KEY_STATUS_DOWN, '0');
    }

    public static function getStatusTotal(): int
    {
        return (int) pm_Settings::get(self::KEY_STATUS_TOTAL, '-1');
    }

    public static function getStatusIncidents(): int
    {
        return (int) pm_Settings::get(self::KEY_STATUS_INCIDENTS, '0');
    }

    /**
     * Cached status scoped to THIS Plesk server only (its hosting domains and
     * their monitors) — drives the per-server home-page widget.
     */
    public static function setServerStatus(int $total, int $monitored, int $attention, int $incidents): void
    {
        pm_Settings::set(self::KEY_SERVER_TOTAL, (string) $total);
        pm_Settings::set(self::KEY_SERVER_MONITORED, (string) $monitored);
        pm_Settings::set(self::KEY_SERVER_ATTENTION, (string) $attention);
        pm_Settings::set(self::KEY_SERVER_INCIDENTS, (string) $incidents);
    }

    public static function getServerTotal(): int
    {
        return (int) pm_Settings::get(self::KEY_SERVER_TOTAL, '-1');
    }

    public static function getServerMonitored(): int
    {
        return (int) pm_Settings::get(self::KEY_SERVER_MONITORED, '0');
    }

    public static function getServerAttention(): int
    {
        return (int) pm_Settings::get(self::KEY_SERVER_ATTENTION, '0');
    }

    public static function getServerIncidents(): int
    {
        return (int) pm_Settings::get(self::KEY_SERVER_INCIDENTS, '0');
    }

    /**
     * White-label brand name shown in the home-page widget instead of the
     * default "Uptimeify". Falls back to the default when unset/blank.
     */
    public static function getBrandName(): string
    {
        $value = trim((string) pm_Settings::get(self::KEY_BRAND_NAME, ''));
        return $value !== '' ? $value : 'Uptimeify';
    }

    public static function setBrandName(string $name): void
    {
        pm_Settings::set(self::KEY_BRAND_NAME, trim($name));
    }

    public static function setCustomerState(int $clientId, string $state): void
    {
        $map = self::getCustomerFilter();
        if ($state === 'sync' || $state === 'skip') {
            $map[(string) $clientId] = $state;
        } else {
            unset($map[(string) $clientId]);
        }
        pm_Settings::set(self::KEY_CUSTOMER_FILTER, json_encode($map, JSON_THROW_ON_ERROR));
    }

    /**
     * The uptimeify customer of the hoster that owns the server CVE monitor ('' = not chosen yet).
     * Never an end customer: the server monitor would otherwise be billed and notified N times.
     */
    public static function getCveServerCustomerPublicId(): string
    {
        return (string) pm_Settings::get(self::KEY_CVE_CUSTOMER, '');
    }

    public static function setCveServerCustomerPublicId(string $publicId): void
    {
        if ($publicId !== self::getCveServerCustomerPublicId()) {
            // A "create anyway" confirmation was given for the previous customer only.
            self::setCveDuplicateOf('');
        }
        pm_Settings::set(self::KEY_CVE_CUSTOMER, $publicId);
    }

    /**
     * Public id of the server CVE monitor this extension created ('' = none). Only this monitor
     * is ever changed by the scheduler.
     */
    public static function getCveServerMonitorPublicId(): string
    {
        return (string) pm_Settings::get(self::KEY_CVE_MONITOR, '');
    }

    public static function setCveServerMonitorPublicId(string $publicId): void
    {
        pm_Settings::set(self::KEY_CVE_MONITOR, $publicId);
        self::setCveMissingProducts([]);
    }

    /**
     * Products of the server CVE monitor that the previous scheduled run did not detect.
     *
     * @return list<string>
     */
    public static function getCveMissingProducts(): array
    {
        $decoded = json_decode((string) pm_Settings::get(self::KEY_CVE_MISSING, ''), true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * @param list<string> $slugs
     */
    public static function setCveMissingProducts(array $slugs): void
    {
        pm_Settings::set(self::KEY_CVE_MISSING, json_encode($slugs, JSON_THROW_ON_ERROR));
    }

    /**
     * Cached CVE product catalog.
     *
     * @return array{at:int, items:list<array<string, mixed>>}|null
     */
    public static function getCveCatalogCache(): ?array
    {
        $decoded = json_decode((string) pm_Settings::get(self::KEY_CVE_CATALOG, ''), true);
        if (!is_array($decoded) || !is_int($decoded['at'] ?? null) || !is_array($decoded['items'] ?? null)) {
            return null;
        }
        return ['at' => $decoded['at'], 'items' => array_values(array_filter($decoded['items'], 'is_array'))];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    public static function setCveCatalogCache(array $items, int $at): void
    {
        pm_Settings::set(self::KEY_CVE_CATALOG, json_encode(['at' => $at, 'items' => $items], JSON_THROW_ON_ERROR));
    }

    /**
     * Public id of the monitor a create attempt collided with (409 monitorAlreadyExists), so the CVE
     * tab can offer "create anyway". '' when there was no collision.
     */
    public static function getCveDuplicateOf(): string
    {
        return (string) pm_Settings::get(self::KEY_CVE_DUPLICATE, '');
    }

    public static function setCveDuplicateOf(string $publicId): void
    {
        pm_Settings::set(self::KEY_CVE_DUPLICATE, $publicId);
    }

    /**
     * The scheduler found changes that need another quota slot and left them for the admin to apply.
     */
    public static function isCveConfirmationNeeded(): bool
    {
        return (bool) pm_Settings::get(self::KEY_CVE_CONFIRM, false);
    }

    public static function setCveConfirmationNeeded(bool $needed): void
    {
        pm_Settings::set(self::KEY_CVE_CONFIRM, $needed ? '1' : '');
    }
}
