# Changelog

All notable changes to this project are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed
- The package bundles Guzzle 7.19.1. No change in behaviour.
- `composer.lock` is now part of the repository. Every build bundles the same library
  versions instead of the newest ones available that day.

### Fixed
- The scheduled sync removes a product from the server CVE monitor only when it is
  missing in two runs in a row. If Plesk left a component out of a single answer, the
  product was removed and added again one run later, and advisories published in
  between were not reported. "Apply changes now" still removes it at once.

## [1.11.0] - 2026-12-11

### Added
- **CVE tab: a CVE monitor for this server.** The extension reads the operating
  system, the Plesk version and the installed server components, maps them to the
  uptimeify CVE catalog and shows the result with a quota preview. Nothing is created
  until you click "Create CVE monitor". The monitor belongs to the new setting
  "Server customer for CVE monitoring" (your own customer, or a new
  "Plesk <hostname>"), never to an end customer.
- A version is only set where Plesk builds the software itself (Plesk, nginx,
  Roundcube, phpMyAdmin). Distribution packages (Apache, databases, mail, FTP, DNS)
  are covered by the distribution entry, so backported fixes cause no false alarms.
- CloudLinux 8/9 is watched as AlmaLinux 8/9, with a visible note that this is an
  approximation. Software without a catalog entry (Ubuntu 20.04, RHEL, CentOS 7,
  qmail, Courier) is listed as a hint and skipped.
- If the server customer already has a CVE monitor that shares a product (for example
  the one of another Plesk server), nothing is created; a second button "Create anyway
  for this server" creates a separate monitor after you confirm again.
- The scheduled sync keeps the products of this one monitor up to date after Plesk
  or OS updates. It only changes entries of products the extension detects itself,
  keeps all other entries and their minimum severity, does nothing when the server
  software could not be read completely, and never creates monitors or touches
  monitors it did not create. A change that needs another quota slot is never applied
  by the scheduled sync; it waits in the CVE tab until you apply it.

## [1.10.0] - 2026-12-08

### Added
- **Setting "Allow paid quota upgrades", off by default.** When the monitor quota
  is full and automatic upgrades are switched on, uptimeify no longer buys the
  next, more expensive tier for an API token without consent
  (`paidQuotaUpgradeNotAuthorized`). Only with this setting does the extension
  agree to it, for manual and scheduled syncs alike.

### Fixed
- **A sync stops at a full quota with automatic upgrades.** The extension did not
  know `paidQuotaUpgradeNotAuthorized`, tried every remaining domain and could
  create customers without a monitor on the way. It now stops at the first
  refusal and explains it, including the tier and price.

## [1.9.6] - 2026-11-25

### Fixed
- **Default monitoring type "HTTP status" / "SSL check" works again.** The
  settings form stored `http status` / `ssl check` (with a space); the API only
  accepts `http_status` / `ssl_check` and rejected every new monitor with a
  `400`. The form now stores the API values, and a value saved by an older
  version is read as the correct one, so nothing has to be saved again.
- **All monitors and customers are read, not only the first page.** The monitor
  list stopped after 200 rows and the customer list would have stopped after
  one page once the API pages it by default (2027-01-18). Larger accounts saw
  monitored domains as unmonitored and customers were created twice. Both
  lists are now read page by page until the API's `total` is reached.
- **Failing monitors are counted in the widgets.** "Needs attention" looked for
  a `status` of `down`, which the API never sends (`status` is only
  active/inactive/maintenance). It now reads the health flags `isDown`,
  `hasCritical` and `hasWarning`; a monitor in a maintenance window is not
  counted.
- **Acknowledged incidents count as open.** The incident counters only counted
  `open` and dropped an incident as soon as somebody acknowledged it.
- **An existing monitor is adopted instead of reported as an error.** When the
  API answers `409 monitorAlreadyExists`, the extension stores the monitor it
  names and treats the domain as monitored.
- **Clear messages for limits.** `targetHostMonitorLimitReached`,
  `targetHostPlatformLimitReached`, `selfServiceQuotaReached`, `quotaRequired`
  and `billingSetupRequired` are explained in English and German instead of
  "uptimeify API error (HTTP 403): Forbidden".
- **Quota detection hardened: error code instead of message text.** A `403`
  now counts as "quota reached" (upgrade prompt, `quota reached` in the sync
  summary) only when the API's error envelope carries `data.code`
  `activeMonitorLimitReached`, `monitorQuotaReached` or
  `monitorQuotaNoHigherTier`. It no longer depends on the wording of the
  message, and an unrelated `403` whose text merely contains "limit reached" is
  no longer mistaken for a quota error. The DNSBL IP limit (`data.code: generic`
  with a message starting `Active IP limit reached`) is also classified as
  quota, but it is still ignored during the best-effort server IP registration
  (behaviour unchanged).

## [1.9.5] - 2026-11-06

### Fixed
- **Ready for the API's new list form.** From 2027-01-18 the Uptimeify API
  answers every list with `{items, total, page, perPage}` and drops the old
  forms. Customers, packages and incidents were read in the old form only and
  would have come back empty or broken; all lists now read both forms.

## [1.9.4] - 2026-07-10

### Fixed
- **`www.` monitors no longer duplicated.** A monitor added manually at
  uptimeify.io as `www.website.de` is now recognised as monitoring the bare
  Plesk domain `website.de`, so the sync no longer re-creates it as a separate
  `website.de` monitor. URL matching (dashboard, incident and server scopes)
  now treats a leading `www.` as equivalent to the bare domain.

## [1.9.3] - 2026-06-05

### Changed
- **`meta.xml` catalog summary refreshed** to mention the two home-page widgets
  (this server / whole account) and the white-label brand name. Metadata only —
  no code or behaviour change.

## [1.9.2] - 2026-06-05

### Changed
- **Catalog description refreshed** for the store listing: documents the two
  home-page widgets (per-server and account-wide) and the white-label brand
  name. Documentation only — no code or behaviour change.

## [1.9.1] - 2026-06-05

### Changed
- **Per-server widget now shows real coverage + health** instead of a thin block:
  monitored domains, how many are online (green), how many need attention (red)
  and open incidents on this server (red), plus an "X of Y domains on this server
  are monitored" caption. Reminder: the figures fill the first time the Dashboard
  is opened (or the scheduled sync runs) under this version, because the home
  widget reads cached values and never calls the API on home-page load.

## [1.9.0] - 2026-06-05

### Added
- **Per-server home-page widget** — a second status block scoped to *this* Plesk
  server only: domains on the server, how many are monitored, how many need
  attention (red) and open incidents on this server's domains (red). It sits
  above the account-wide block, since the server's own health is what the
  operator cares about most. Both blocks read cached values (no API call on
  home-page load); server-scoped incidents are matched from the org incident
  list by website URL.

## [1.8.0] - 2026-06-05

### Added
- **White-label brand name** (Settings → step 2): set a custom brand name that
  replaces “Uptimeify” in the Plesk home-page widget and page titles. Defaults to
  “Uptimeify” when left blank.
- **Richer home-page widget**: the status block is now a stat row — total
  monitors, how many need attention (red) and open incidents (red) — with an
  “Open <brand>” button. The figures reflect your whole uptimeify organization
  (account-wide health), not just this server's domains.
- **Open-incident metric**: `Api\Client::listIncidents()` (GET `/api/incidents`)
  and a cached `status.incidents` count, populated best-effort on dashboard load
  and scheduled sync so the widget never makes a blocking API call.

## [1.7.0] - 2026-06-05

### Added
- **Home page widget (new SPV dashboard)** via `Plesk\SDK\Hook\Home`: a status
  block (`plib/hooks/Home.php` + `Modules_Uptimeify_Hook_StatusBlock`) showing
  the cached monitoring status and a link into Uptimeify. Works on Plesk 18.0.60+.

### Removed
- The legacy `pm_Promo_AdminHome` widget, which is not rendered by the new
  personalised dashboard in current Plesk.

## [1.6.4] - 2026-06-05

### Fixed
- Home widget: removed the custom isActive() override (not part of the documented
  API) which could hide the promo; it now always renders, matching the canonical
  Plesk example.

## [1.6.3] - 2026-06-05

### Fixed
- **Home widget still not shown**: Plesk requires the exact class name
  `Modules_<Id>_Promo_AdminHome` in `plib/library/Promo/AdminHome.php` (per the
  official docs). Renamed from `Promo_Home` so Plesk auto-loads it.

## [1.6.2] - 2026-06-05

### Fixed
- **Home widget did not appear.** It needed no pm_Hook_Promos wrapper (Plesk
  discovers pm_Promo_AdminHome subclasses directly) and each promo method must
  call pm_Context::init() first, since promos run outside the extension context.

## [1.6.1] - 2026-06-05

### Fixed
- Add return types to the home-widget promo methods so PHPStan passes (no
  functional change over 1.6.0).

## [1.6.0] - 2026-06-05

### Added
- **Admin home-page widget** — shows the monitoring status (all nominal / N need
  attention) and links into Uptimeify. Implemented via the correct Plesk hook
  (`pm_Hook_Promos` → `pm_Promo_AdminHome`); reads a cached status so it never
  makes a blocking API call on home-page load.

### Fixed
- The previous widget never worked: it extended a non-existent `pm_Hook_HomePage`
  and lived in `plib/hooks/` (not autoloaded). Removed.

## [1.5.1] - 2026-06-05

### Fixed
- **Filter tab was unreachable**: Plesk's native tab bar does not render in this
  setup, so the Dashboard/Filter/Settings navigation is now an explicit link bar
  shown at the top of every page.

### Notes
- Service-plan level filtering was evaluated and intentionally **not** pursued:
  Plesk plan names are not unique (scoped per provider) and the domain→plan
  mapping requires fragile XML-RPC. Customer-level filtering covers the need.

## [1.5.0] - 2026-06-05

### Added
- **Filter tab with customer black/whitelist.** A new "Filter" tab lets you choose
  a mode (blacklist = sync all except excluded, or whitelist = sync only included)
  and set each Plesk customer to Default / Always sync / Never sync.
- Auto-sync, bulk sync and the dashboard now respect the filter; excluded
  customers' domains are hidden from the dashboard with a count + link to Filter.
- Precedence: domain "Ignore" > customer filter > mode default.

## [1.4.2] - 2026-06-04

### Changed
- The DNSBL server-IP entry is now labelled `Plesk: <hostname>` (server
  hostname), matching the `Plesk: <domain>` website naming, instead of the
  generic "Plesk Server IP".

## [1.4.1] - 2026-06-04

### Changed
- Preview/ignored domains no longer show an "Enable" button. Preview domains
  (`*.plesk.page`) show only the tag; manually ignored domains show only
  "Stop ignoring".

## [1.4.0] - 2026-06-04

### Added
- **Ignore function**: exclude any domain from sync ("Ignore" / "Stop ignoring"
  per row). Ignored domains are skipped by auto-sync and bulk sync.
- **Plesk preview domains** (`*.plesk.page`) are now ignored by default — they
  are never auto-synced and are shown muted with a "(Plesk preview domain)" tag.
  They can still be enabled manually per row if desired.

### Changed
- Bulk and scheduled sync skip ignored and preview domains; their checkboxes are
  removed so they cannot be bulk-selected.

## [1.3.3] - 2026-06-04

### Changed
- The dashboard **status is now localized** (e.g. "Aktiv" instead of the raw API
  "active").

## [1.3.2] - 2026-06-04

### Changed
- **DNSBL server IP is registered per customer** (once per customer+IP), so every
  customer hosted on the server gets its own blacklist notifications. Redundant
  attempts within a sync run are skipped and "already exists" responses are
  treated as success.

## [1.3.1] - 2026-06-04

### Fixed
- **Enable/sync failed with a forgery-protection (CSRF) error**: the dashboard
  AJAX calls now read Plesk's `forgery_protection_token` meta tag and send it as
  both the `X-Forgery-Protection-Token` header and the form field.

### Changed
- **No more browser pop-ups.** Action results use Plesk's native status messages
  (shown after reload); the delete confirmation is now an inline "Remove / Cancel"
  control instead of a `window.confirm` dialog; transport errors show an inline
  Plesk-styled message box.

## [1.3.0] - 2026-06-04

### Added
- **Selective sync**: a checkbox per unmonitored domain (with a select-all
  header) and a **"Sync selected"** button to mirror & monitor just the chosen
  domains, alongside the existing "Mirror & sync all".

## [1.2.4] - 2026-06-04

### Changed
- The dashboard per-domain **package dropdown is pre-selected** with the default
  package configured in Settings.

## [1.2.3] - 2026-06-04

### Fixed
- **Plesk customer name now resolves correctly**: used the wrong client property
  key (`company`); the valid Plesk key is `cname`. Customer names (company, then
  contact person, then login) now show in the dashboard and drive customer
  matching/creation.

## [1.2.2] - 2026-06-04

### Fixed
- **Empty "Plesk customer" column**: reading a missing client property (e.g.
  `company`) threw and blanked the whole owner. Each property is now read
  defensively with `pname`/login fallbacks.
- **No way back to Settings from the dashboard**: tabs now render via
  `view->tabs`, plus an explicit "Settings" button on the dashboard.

### Changed
- The "Customer" column now shows the target customer (→ Plesk customer) for
  unmonitored domains instead of staying blank.

## [1.2.1] - 2026-06-04

### Fixed
- Whitespace in the install hook scripts so php-cs-fixer passes. No functional
  change over 1.2.0.

## [1.2.0] - 2026-06-04

### Fixed
- **Scheduled sync never registered**: the install hook used a non-existent
  `pm_Scheduler_Task::setScript()`. It now uses `setCmd()` + a proper cron
  schedule, so the background sync actually runs.

### Added
- **Configurable sync frequency** (every 15 min / 30 min / hourly / daily). The
  Plesk scheduled task is (re)registered whenever the sync settings are saved.
- Settings are now grouped into "Automatic synchronization" (enable, frequency,
  mirror customers, default package) and "Monitor defaults" (type, check
  interval), plus optional DNSBL.

## [1.1.1] - 2026-06-04

### Fixed
- Add missing array type annotations (`enable()`, `createMonitor()`) so PHPStan
  level 6 passes. No functional change over 1.1.0.

## [1.1.0] - 2026-06-04

### Added
- **Mirror Plesk customers into uptimeify (1:1).** Each Plesk customer (client)
  maps to a uptimeify customer — matched by email then name, auto-created with the
  default package when missing. Domains become monitors under the right customer.
- **"Mirror & sync all"** one-click bulk provisioning of customers + monitors.
- **Per-domain customer choice** on the dashboard: default "Auto: <Plesk customer>"
  or override via dropdown; package selectable for newly created customers.
- Dashboard now shows the owning Plesk customer and the mapped uptimeify customer.

### Changed
- Replaced the single "default customer" setting with "Mirror Plesk customers"
  plus a "default package for new customers".
- Corrected the DNSBL description: it is **included in the package** (bound by the
  IP quota), not a separate add-on.

### Fixed
- DNSBL server-IP registration now uses the real per-customer endpoint during
  monitor creation.

## [1.0.7] - 2026-06-04

### Fixed
- **`HTTP 400: Organization ID required`** on the dashboard: the organization is
  derived from the API token, so `organizationId` is no longer forced onto
  `listCustomers` (passing `0` made the API reject the request). It is now sent
  only when a valid id is known.

### Changed
- "Connected" state is now tracked by an explicit validation flag instead of the
  organization id (which the API does not always return), so the setup wizard
  works even when the org id is absent. Stored tokens are auto-validated on the
  Settings page after an upgrade.

## [1.0.6] - 2026-06-04

### Fixed
- **Fatal `Call to undefined method pm_Domain::getAsciiName()`** when opening the
  dashboard: use the real `pm_Domain` API (`getName()` already returns the ASCII
  name, plus `getDisplayName()`), and harden server-IP detection. Corrected the
  test SDK stub so PHPStan catches such mismatches in future.

## [1.0.5] - 2026-06-04

### Changed
- Surface the underlying transport error (cURL message) on connection failures
  instead of a generic "could not reach" message, to make network/DNS/proxy
  issues diagnosable.
- Raise the API timeout from 5s to 10s for slower outbound networks.

## [1.0.4] - 2026-06-04

### Fixed
- **Fatal `Failed opening required vendor/autoload.php`** when using the API:
  Composer dependencies are now bundled under `plib/vendor/` (so Plesk auto-loads
  them) and the client loads the autoloader via `pm_Context::getPlibDir()` instead
  of a brittle relative path.

## [1.0.3] - 2026-06-04

### Fixed
- **Translations not resolving** (`[[key]]` shown everywhere): Plesk locale files
  must assign to a `$messages` variable, not `return` the array.
- **Custom theme broke the Plesk layout**: removed the dark stylesheet; the UI now
  uses native Plesk styling (`list` tables, default form/colors).

### Added
- **Setup wizard**: the Settings tab is now a two-step flow — Step 1 connects and
  validates the API token; Step 2 (only after a successful connection) configures
  sync defaults with populated customer/package dropdowns.

## [1.0.2] - 2026-06-04

### Fixed
- **Missing "Open" button**: added `htdocs/index.php` entry point so Plesk
  exposes the extension UI.
- **Missing catalog icon**: added `_meta/icons/` PNGs (32/64/128/160) using the
  uptimeify brand mark.
- **Wrong version in Plesk**: corrected `meta.xml` field semantics — `<version>`
  now holds the SemVer (shown in Plesk) and `<release>` is an integer build
  number. The release workflow now verifies the tag against `<version>`.

### Added
- `DESCRIPTION.md` long-form catalog description.
- Real uptimeify logo for the in-app dark UI (`htdocs/css/logo.svg`).

### Changed
- `bin/build.sh` now bundles `_meta/` and `DESCRIPTION.md` into the package.

## [1.0.1] - 2026-06-04

### Changed
- Bump GitHub Actions to Node.js 24 compatible majors: `actions/checkout@v6`,
  `actions/cache@v5`, `actions/upload-artifact@v7`,
  `softprops/action-gh-release@v3`.

## [1.0.0] - 2026-06-04

### Added
- Initial release.
- Settings tab: organization API token, connection handshake, sync defaults.
- Domain dashboard matching local Plesk domains to uptimeify monitors.
- Per-domain enable (choose customer + package) and one-click disable.
- Hourly scheduled sync with optional auto-create for new domains.
- Quota (`403 limit reached`) handling with upgrade CTA.
- Optional DNSBL server-IP registration.
- Admin home page widget.
- GitHub Actions CI (lint, PHPStan, PHPUnit) and tag-based release pipeline.

[Unreleased]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.9.5...HEAD
[1.9.5]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.9.4...v1.9.5
[1.9.4]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.9.3...v1.9.4
[1.9.3]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.9.2...v1.9.3
[1.9.2]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.9.1...v1.9.2
[1.9.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.8.0...v1.9.0
[1.8.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.7.0...v1.8.0
[1.7.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.6.4...v1.7.0
[1.6.4]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.6.3...v1.6.4
[1.6.3]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.6.2...v1.6.3
[1.6.2]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.6.1...v1.6.2
[1.6.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.6.0...v1.6.1
[1.6.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.5.1...v1.6.0
[1.5.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.4.2...v1.5.0
[1.4.2]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.4.1...v1.4.2
[1.4.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.3.3...v1.4.0
[1.3.3]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.3.2...v1.3.3
[1.3.2]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.3.1...v1.3.2
[1.3.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.2.4...v1.3.0
[1.2.4]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.2.3...v1.2.4
[1.2.3]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.7...v1.1.0
[1.0.7]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.6...v1.0.7
[1.0.6]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/haupt-pascal/uptimeify-plesk/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/haupt-pascal/uptimeify-plesk/releases/tag/v1.0.0
