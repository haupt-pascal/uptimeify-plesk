<?php

/**
 * CLI entry point for the scheduled (cron) synchronization.
 *
 * Registered by post-install.php via pm_Scheduler to run hourly. It reconciles
 * local Plesk domains with uptimeify monitors and (optionally) auto-creates
 * monitors for new domains under the configured default customer + package.
 * Afterwards it updates the products of the server CVE monitor, if one was created.
 *
 * Run manually for debugging:
 *   plesk php /usr/local/psa/admin/htdocs/modules/uptimeify/scripts/sync.php
 */

declare(strict_types=1);

if (!Modules_Uptimeify_Settings::isAutoSyncEnabled()) {
    fwrite(STDOUT, "uptimeify: scheduled sync disabled, nothing to do.\n");
    exit(0);
}

if (!Modules_Uptimeify_Settings::hasApiToken()) {
    fwrite(STDERR, "uptimeify: no API token configured.\n");
    exit(1);
}

$exitCode = 0;

try {
    $summary = Modules_Uptimeify_Sync_DomainSyncService::create()->reconcile();
    fwrite(STDOUT, sprintf(
        "uptimeify sync: customers=%d monitors=%d skipped=%d errors=%d\n",
        $summary['customersCreated'],
        $summary['websitesCreated'],
        $summary['skipped'],
        count($summary['errors']),
    ));
    foreach ($summary['errors'] as $error) {
        fwrite(STDERR, '  - ' . $error . "\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'uptimeify sync failed: ' . $e->getMessage() . "\n");
    $exitCode = 1;
}

// Keep the server CVE monitor (only one this extension created) in step with the installed
// software. Separate from the website sync: a failure here never undoes or blocks it.
try {
    fwrite(STDOUT, 'uptimeify cve: ' . Modules_Uptimeify_Sync_CveSyncService::create()->maintain() . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'uptimeify cve maintenance failed: ' . $e->getMessage() . "\n");
    $exitCode = 1;
}

exit($exitCode);
