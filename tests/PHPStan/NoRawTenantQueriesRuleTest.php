<?php

declare(strict_types=1);

namespace Tests\PHPStan;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\PHPStan\Data\AllowedReport;
use Tools\PHPStan\NoRawTenantQueriesRule;

/**
 * @extends RuleTestCase<NoRawTenantQueriesRule>
 */
class NoRawTenantQueriesRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoRawTenantQueriesRule(['orders', 'customers', 'menu_items'], [AllowedReport::class]);
    }

    public function test_it_rejects_every_unscoped_route_to_tenant_data(): void
    {
        $file = __DIR__.'/data/raw-queries.php';
        $lines = [];

        foreach ($this->gatherAnalyserErrors([$file]) as $error) {
            $lines[] = $error->getLine();
        }

        sort($lines);

        // Every statement in bad(), and nothing in good() or the allow-listed class.
        $this->assertSame(range(15, 26), array_values(array_unique($lines)));
    }
}
