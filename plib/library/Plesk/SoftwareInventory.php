<?php

/**
 * Reads what software runs on this Plesk server, for the CVE monitor suggestion.
 *
 * Sources: pm_ProductInfo (OS name/version, Plesk version) and the XML API request
 * `<server><get><components/></get></server>` (name + version per installed component).
 * Every read is best-effort: a failing or unexpected source yields nothing for that
 * part and never throws, like DomainRepository.
 *
 * @see https://github.com/plesk/pm-api-stubs/blob/master/pm/ProductInfo.php
 * @see https://docs.plesk.com/en-US/obsidian/api-rpc/about-xml-api/reference/managing-plesk-server/getting-server-information/response-packet-structure-and-samples/components.37001/
 */

declare(strict_types=1);

class Modules_Uptimeify_Plesk_SoftwareInventory
{
    private const COMPONENTS_REQUEST = '<server><get><components/></get></server>';

    /**
     * Server-level request: run it as the Plesk admin, also from the scheduler.
     *
     * @see https://docs.plesk.com/en-US/obsidian/extensions-guide/plesk-features-available-for-extensions/communicate-with-plesk-api/xml-api.71086/
     */
    private const ADMIN_LOGIN = 'admin';

    /**
     * @return array{osName:?string, osVersion:?string, pleskVersion:?string, components:array<string, string>}
     */
    public function read(): array
    {
        return [
            'osName'       => self::safe(static fn () => pm_ProductInfo::getOsName()),
            'osVersion'    => self::safe(static fn () => pm_ProductInfo::getOsVersion()),
            'pleskVersion' => self::safe(static fn () => pm_ProductInfo::getVersion()),
            'components'   => $this->components(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function components(): array
    {
        try {
            $response = pm_ApiRpc::getService()->call(self::COMPONENTS_REQUEST, self::ADMIN_LOGIN);
        } catch (Throwable) {
            return [];
        }
        return $response instanceof SimpleXMLElement ? self::parseComponents((string) $response->asXML()) : [];
    }

    /**
     * Component name => raw version string from a `server get components` response.
     * An error result, broken XML or a component without a name gives no entry.
     *
     * @return array<string, string>
     */
    public static function parseComponents(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($doc === false) {
            return [];
        }

        $components = [];
        foreach ($doc->xpath('//result[status="ok"]/components/component') ?: [] as $component) {
            $name = trim((string) $component->name);
            if ($name !== '') {
                $components[$name] = trim((string) $component->version);
            }
        }
        return $components;
    }

    /**
     * @param callable(): mixed $read
     */
    private static function safe(callable $read): ?string
    {
        try {
            $value = $read();
        } catch (Throwable) {
            return null;
        }
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
