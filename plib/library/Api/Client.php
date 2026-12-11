<?php

/**
 * Thin, typed HTTP client for the uptimeify.io REST API.
 *
 * Uses Guzzle (PSR-18) with a strict 5 second timeout so the Plesk UI stays
 * responsive. All requests are authenticated with the organization-scoped
 * Bearer token (prefix "wsm_").
 *
 * @see https://uptimeify.io/docs/api
 */

declare(strict_types=1);

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

class Modules_Uptimeify_Api_Client
{
    private const BASE_URL = 'https://uptimeify.io';
    private const TIMEOUT  = 10.0;

    /**
     * `data.code` values (HTTP 403) that mean a monitor quota is exhausted
     * (monitoring-app server/lib/quota/monitor-quota.ts).
     */
    private const QUOTA_CODES = [
        'activeMonitorLimitReached',
        'monitorQuotaReached',
        'monitorQuotaNoHigherTier',
        self::PAID_QUOTA_CODE,
    ];

    /** The quota is full and the next tier costs more; the caller did not send allowPaidQuotaUpgrade. */
    private const PAID_QUOTA_CODE = 'paidQuotaUpgradeNotAuthorized';

    /**
     * The DNSBL IP limit has no code of its own: 403 with `data.code: generic` and a
     * statusMessage starting with this exact text (server/api/customers/[id]/ips.post.ts).
     */
    private const IP_LIMIT_CODE   = 'generic';
    private const IP_LIMIT_PREFIX = 'Active IP limit reached';

    /**
     * `data.code` values that get a clear, translated message (locale key `error.api.<code>`)
     * instead of the API's bare "Forbidden".
     */
    private const EXPLAINED_CODES = [
        'targetHostMonitorLimitReached',
        'targetHostPlatformLimitReached',
        'selfServiceQuotaReached',
        'quotaRequired',
        'billingSetupRequired',
    ];

    /** Upper bound for the page loop, in case a server ignores `page` and repeats page 1 forever. */
    private const MAX_PAGES = 500;

    private ClientInterface $http;

    /**
     * @param ClientInterface|null $http Optional pre-configured HTTP client (tests inject a mock handler).
     *                                   It must be built with `'http_errors' => false` like the default
     *                                   client, otherwise Guzzle throws on 4xx/5xx before the error
     *                                   envelope can be mapped to typed exceptions.
     */
    public function __construct(private readonly string $token, ?ClientInterface $http = null)
    {
        if ($http !== null) {
            $this->http = $http;
            return;
        }

        // Guzzle is bundled into plib/vendor. Plesk auto-includes it, but we
        // require it defensively so the client also works from the cron CLI.
        $autoload = rtrim(pm_Context::getPlibDir(), '/') . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }

        $this->http = new GuzzleClient([
            'base_uri'        => self::BASE_URL,
            'timeout'         => self::TIMEOUT,
            'connect_timeout' => self::TIMEOUT,
            'http_errors'     => false,
            'headers'         => [
                'Authorization' => 'Bearer ' . $this->token,
                'Accept'        => 'application/json',
                'User-Agent'    => 'uptimeify-plesk/1.0',
            ],
        ]);
    }

    public static function fromSettings(): self
    {
        return new self(Modules_Uptimeify_Settings::getApiToken());
    }

    /**
     * Validate the token by resolving the organization it belongs to.
     *
     * @return array<string, mixed> Raw organization payload (id, name, ...).
     */
    public function getOrganization(): array
    {
        return $this->request('GET', '/api/organization');
    }

    /**
     * List customers. The organization is derived from the token; only pass an
     * explicit id when it is genuinely known (> 0) — passing 0 makes the API
     * reject the request with "Organization ID required".
     *
     * @return list<array<string, mixed>>
     */
    public function listCustomers(?int $organizationId = null): array
    {
        // `envelope=items` asks for the paged list form (default from 2027-01-18, max 100 per page).
        $query = ['envelope' => 'items', 'perPage' => 100];
        if ($organizationId !== null && $organizationId > 0) {
            $query['organizationId'] = $organizationId;
        }
        return $this->requestAllPages('/api/customers', $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCustomer(string $customerPublicId): array
    {
        return $this->request('GET', '/api/customers/' . rawurlencode($customerPublicId));
    }

    /**
     * @return array<string, mixed> The created customer record.
     */
    public function createCustomer(string $name, string $email, string $packageType): array
    {
        $data = $this->request('POST', '/api/customers', [
            'json' => [
                'name'        => $name,
                'email'       => $email,
                'packageType' => $packageType,
            ],
        ]);
        return $data['customer'] ?? $data;
    }

    /**
     * Change a customer's assigned package. Affects ALL websites of the customer.
     *
     * @return array<string, mixed>
     */
    public function changePackage(string $customerPublicId, string $packageType): array
    {
        return $this->request('PATCH', '/api/customers/' . rawurlencode($customerPublicId), [
            'json' => ['packageType' => $packageType],
        ]);
    }

    /**
     * @return list<array<string, mixed>> Package configs incl. displayName, maxUrls, ...
     */
    public function listPackageConfigs(): array
    {
        return self::unwrapList($this->request('GET', '/api/package-configs'));
    }

    /**
     * @return list<array<string, mixed>> Website monitors (items array is unwrapped).
     */
    public function listWebsites(?string $customerPublicId = null): array
    {
        // skipMetrics: the extension reads identity and health flags only, never uptime or
        // response-time figures, so the API can skip those queries. 200 is the server's cap.
        $query = ['perPage' => 200, 'skipMetrics' => 1];
        if ($customerPublicId !== null && $customerPublicId !== '') {
            $query['customerId'] = $customerPublicId;
        }
        return $this->requestAllPages('/api/websites', $query);
    }

    /**
     * Create a website monitor for a customer.
     *
     * @param bool $allowPaidQuotaUpgrade Consent that a full quota may move the organization to the
     *                                    next, more expensive tier. Raises the bill.
     *
     * @return array<string, mixed> The created website record.
     */
    public function createWebsite(
        string $customerPublicId,
        string $name,
        string $url,
        string $monitoringType = 'combined',
        int $checkInterval = 5,
        bool $allowPaidQuotaUpgrade = false,
    ): array {
        return $this->request('POST', '/api/websites', [
            'json' => [
                'customerId'     => $customerPublicId,
                'name'           => $name,
                'url'            => $url,
                'monitoringType' => $monitoringType,
                'checkInterval'  => $checkInterval,
            ] + ($allowPaidQuotaUpgrade ? ['allowPaidQuotaUpgrade' => true] : []),
        ]);
    }

    /**
     * Change monitoring status: active | inactive | maintenance.
     *
     * @return array<string, mixed>
     */
    public function changeWebsiteStatus(string $websitePublicId, string $status): array
    {
        return $this->request('PATCH', '/api/websites/' . rawurlencode($websitePublicId), [
            'json' => ['status' => $status],
        ]);
    }

    public function deleteWebsite(string $websitePublicId): bool
    {
        $data = $this->request('DELETE', '/api/websites/' . rawurlencode($websitePublicId));
        return (bool) ($data['success'] ?? true);
    }

    /**
     * Register a server IP for DNSBL / blacklist monitoring (add-on).
     *
     * @return array<string, mixed>
     */
    public function createCustomerIp(string $customerPublicId, string $ipAddress, string $label): array
    {
        return $this->request('POST', '/api/customers/' . rawurlencode($customerPublicId) . '/ips', [
            'json' => [
                'ipAddress' => $ipAddress,
                'label'     => $label,
                'status'    => 'active',
            ],
        ]);
    }

    /**
     * List incidents for the organization. The organization is derived from the
     * token; only pass an explicit id when it is genuinely known (> 0). The
     * `includeTotal=1` envelope ({incidents, total, ...}) is unwrapped here.
     *
     * @return list<array<string, mixed>>
     */
    public function listIncidents(?int $organizationId = null, int $limit = 500): array
    {
        $query = ['includeTotal' => 1, 'limit' => $limit];
        if ($organizationId !== null && $organizationId > 0) {
            $query['organizationId'] = $organizationId;
        }
        return self::unwrapList($this->request('GET', '/api/incidents', ['query' => $query]), 'incidents');
    }

    /**
     * @return array<string, mixed> Uptime stats for a single website.
     */
    public function getUptimeStats(string $websitePublicId): array
    {
        return $this->request('GET', '/api/websites/' . rawurlencode($websitePublicId) . '/uptime-stats');
    }

    /**
     * The CVE product catalog (slug, source, branches[].key, supportsVersion).
     *
     * @return list<array<string, mixed>>
     */
    public function listCveProducts(): array
    {
        return $this->requestAllPages('/api/cve-products', ['perPage' => 200]);
    }

    /**
     * @return array<string, mixed> The CVE monitor incl. `products[]` (product.slug, branch, version, minSeverity).
     */
    public function getCveMonitor(string $monitorPublicId): array
    {
        return $this->request('GET', '/api/cve-monitors/' . rawurlencode($monitorPublicId));
    }

    /**
     * Create a CVE monitor. A 409 `monitorAlreadyExists` (same product and branch on another
     * monitor of this customer) arrives as ApiException with `apiData.existingPublicId`.
     *
     * @param list<array<string, string>> $products Entries {productSlug, branch?, version?, minSeverity?}.
     * @param bool $allowDuplicate Create even if the customer has a CVE monitor sharing a product and branch.
     * @return array<string, mixed> The created monitor.
     */
    public function createCveMonitor(
        string $customerPublicId,
        string $name,
        array $products,
        bool $allowPaidQuotaUpgrade,
        bool $allowDuplicate = false,
    ): array {
        return $this->request('POST', '/api/cve-monitors', [
            'json' => [
                'customerId' => $customerPublicId,
                'name'       => $name,
                'products'   => $products,
            ] + ($allowPaidQuotaUpgrade ? ['allowPaidQuotaUpgrade' => true] : [])
              + ($allowDuplicate ? ['allowDuplicate' => true] : []),
        ]);
    }

    /**
     * Replace the product list of a CVE monitor (entries with the same product and branch keep their findings).
     *
     * @param list<array<string, string>> $products
     * @return array<string, mixed> The updated monitor.
     */
    public function updateCveMonitorProducts(string $monitorPublicId, array $products, bool $allowPaidQuotaUpgrade): array
    {
        return $this->request('PATCH', '/api/cve-monitors/' . rawurlencode($monitorPublicId), [
            'json' => ['products' => $products] + ($allowPaidQuotaUpgrade ? ['allowPaidQuotaUpgrade' => true] : []),
        ]);
    }

    /**
     * What a product count means for the monitor quota (slotsBefore/After, delta, quotaFull, autoUpgrade).
     *
     * @return array<string, mixed>
     */
    public function cveQuotaPreview(int $productCount, ?string $monitorPublicId = null): array
    {
        $query = ['productCount' => $productCount];
        if ($monitorPublicId !== null && $monitorPublicId !== '') {
            $query['monitorId'] = $monitorPublicId;
        }
        return $this->request('GET', '/api/cve-monitors/quota-preview', ['query' => $query]);
    }

    /**
     * The rows of a list response, in either of the API's two list forms.
     *
     * On 2027-01-18 the Uptimeify API makes `{items, total, page, perPage}` the default for
     * every list endpoint and drops the old forms (a bare array, or a named key such as
     * `incidents`). Reading both keeps the extension working before and after that date.
     *
     * @param mixed $data Decoded response body.
     * @return list<array<string, mixed>>
     */
    public static function unwrapList($data, ?string $legacyKey = null): array
    {
        if (!is_array($data)) {
            return [];
        }
        $items = $data['items'] ?? ($legacyKey !== null ? ($data[$legacyKey] ?? $data) : $data);
        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * Read a paged list to the end: request page after page until `total` rows are collected.
     * A response without `total` (the old bare array) is complete after the first request.
     *
     * @param array<string, scalar> $query
     * @return list<array<string, mixed>>
     */
    private function requestAllPages(string $path, array $query): array
    {
        $rows = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $data     = $this->request('GET', $path, ['query' => $query + ['page' => $page]]);
            $pageRows = self::unwrapList($data);
            $rows     = array_merge($rows, $pageRows);

            $total = $data['total'] ?? null;
            if ($pageRows === [] || !is_int($total) || count($rows) >= $total) {
                break;
            }
        }
        return $rows;
    }

    /**
     * Perform a request and decode the JSON body, mapping HTTP errors to typed exceptions.
     *
     * @param array<string, mixed> $options
     * @return array<int|string, mixed>
     *
     * @throws Modules_Uptimeify_Api_Exception_ApiException
     */
    private function request(string $method, string $path, array $options = []): array
    {
        try {
            $response = $this->http->request($method, $path, $options);
        } catch (ConnectException $e) {
            throw new Modules_Uptimeify_Api_Exception_ApiException(
                'Could not reach uptimeify.io: ' . $e->getMessage(),
                0,
                $e,
            );
        } catch (RequestException $e) {
            throw new Modules_Uptimeify_Api_Exception_ApiException($e->getMessage(), 0, $e);
        }

        $this->assertSuccess($response);

        $body = (string) $response->getBody();
        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new Modules_Uptimeify_Api_Exception_ApiException('Unexpected API response: ' . $body);
        }

        return $decoded;
    }

    private function assertSuccess(ResponseInterface $response): void
    {
        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return;
        }

        $body    = (string) $response->getBody();
        $decoded = json_decode($body, true);
        $message = is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['error'] ?? $body) : $body;

        if ($status === 401) {
            throw new Modules_Uptimeify_Api_Exception_UnauthorizedException(
                'Invalid or expired API token.',
            );
        }

        $data = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $code = is_string($data['code'] ?? null) ? $data['code'] : '';

        if ($status === 403 && is_array($decoded) && self::isQuotaError($decoded)) {
            // The API's own text names the tier and its price, which the admin has to know to decide.
            throw new Modules_Uptimeify_Api_Exception_QuotaExceededException(
                $code === self::PAID_QUOTA_CODE
                    ? pm_Locale::lmsg('error.paidQuota', ['detail' => $message])
                    : pm_Locale::lmsg('error.quota'),
            );
        }

        if (in_array($code, self::EXPLAINED_CODES, true)) {
            $text = pm_Locale::lmsg('error.api.' . $code, [
                'host'  => is_scalar($data['host'] ?? null) ? (string) $data['host'] : '',
                'limit' => is_scalar($data['limit'] ?? null) ? (string) $data['limit'] : '',
            ]);
        } else {
            $text = sprintf('uptimeify API error (HTTP %d): %s', $status, $message);
        }

        $exception          = new Modules_Uptimeify_Api_Exception_ApiException($text, $status);
        $exception->apiCode = $code;
        $exception->apiData = $data;
        throw $exception;
    }

    /**
     * Quota is detected only from the machine code in the Nitro error envelope
     * `{ statusCode, statusMessage, message, data: { code } }` — never from free text,
     * except for the one IP-limit message that the API sends with the code `generic`.
     *
     * @param array<mixed> $envelope Decoded error body of a 403 response.
     */
    private static function isQuotaError(array $envelope): bool
    {
        $data = $envelope['data'] ?? null;
        $code = is_array($data) && is_string($data['code'] ?? null) ? $data['code'] : '';

        if (in_array($code, self::QUOTA_CODES, true)) {
            return true;
        }

        $statusMessage = is_string($envelope['statusMessage'] ?? null) ? $envelope['statusMessage'] : '';

        return $code === self::IP_LIMIT_CODE && str_starts_with($statusMessage, self::IP_LIMIT_PREFIX);
    }
}
