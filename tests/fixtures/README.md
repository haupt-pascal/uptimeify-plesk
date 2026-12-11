# Test fixtures

## cve-products.json

Subset of `GET /api/cve-products` (uptimeify API, "List CVE Products",
https://uptimeify.io/docs/api/monitors/cve-monitors/list-cve-products). Slugs and
branch keys are copied from the production catalog seed (website-monitoring
migration `0395_cve_product_seed.sql`). Only the products the extension can map are
included.

## plesk/

There is no Plesk test server. These files are built from the response shapes in
the official Plesk documentation, not captured from a real server.

- `server-get-components.xml`: XML API `<server><get><components/></get></server>`.
  Structure (`result/status`, `components/component/name`, `component/version`, both
  required strings; `version` may also say the component is not installed) from
  https://docs.plesk.com/en-US/obsidian/api-rpc/about-xml-api/reference/managing-plesk-server/getting-server-information/response-packet-structure-and-samples/components.37001/
  (new location: https://docs.plesk.com/en/developer-guide/remote-api-guide/about-xml-api/reference/managing-plesk-server/getting-server-information-components/).
  The documentation does not list the component names or the version format. The
  names used here (`nginx`, `apache`, `mysqlgroup`, `postfix`, `dovecot`, ...) and the
  package-style versions (`1.26.2-1.debian12`) are assumptions; the parser accepts
  several aliases per product and skips anything it does not recognise.
- `server-get-components-error.xml`: an XML API error result; Plesk reports
  errors in the `errcode` and `errtext` nodes next to `status` `error` (the code
  value here is illustrative), see
  https://docs.plesk.com/en-US/obsidian/api-rpc/about-xml-api/xml-api-errors.34736/

OS names come from the constants of `pm_ProductInfo` in the official API stubs
(`OS_DEBIAN` = `Debian`, `OS_UBUNTU` = `Ubuntu`, `OS_ALMALINUX` = `AlmaLinux`,
`OS_ROCKY` = `Rocky`, `OS_CLOUDLINUX` = `CloudLinux`, `OS_CENTOS` = `CentOS`,
`OS_REDHAT` = `RedHat`):
https://github.com/plesk/pm-api-stubs/blob/master/pm/ProductInfo.php
