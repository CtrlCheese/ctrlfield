<?php

declare(strict_types=1);

namespace CtrlField\Tests\Unit\Compat\Acf;

use CtrlField\Compat\Acf\AcfServiceProvider;
use PHPUnit\Framework\TestCase;

final class AcfServiceProviderTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_wp_options'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_wp_options']);
    }

    public function test_acf_functions_are_off_until_the_site_turns_them_on(): void
    {
        $this->assertFalse(AcfServiceProvider::isEnabled());

        $GLOBALS['_wp_options'][AcfServiceProvider::OPTION] = 1;
        $this->assertTrue(AcfServiceProvider::isEnabled());
    }
}
