<?php

declare(strict_types=1);

namespace Uptimeify\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A "create anyway" confirmation belongs to the server customer it was given for.
 */
final class CveSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        \pm_Settings::reset();
    }

    public function testChangingTheServerCustomerDropsThePendingDuplicateConfirmation(): void
    {
        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-a');
        \Modules_Uptimeify_Settings::setCveDuplicateOf('cve-other');

        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-b');

        self::assertSame('', \Modules_Uptimeify_Settings::getCveDuplicateOf());
    }

    public function testSavingTheSameServerCustomerKeepsIt(): void
    {
        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-a');
        \Modules_Uptimeify_Settings::setCveDuplicateOf('cve-other');

        \Modules_Uptimeify_Settings::setCveServerCustomerPublicId('cust-a');

        self::assertSame('cve-other', \Modules_Uptimeify_Settings::getCveDuplicateOf());
    }
}
