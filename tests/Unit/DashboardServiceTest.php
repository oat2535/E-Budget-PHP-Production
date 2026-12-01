<?php

namespace Tests\Unit;

use App\Models\SystemSetting;
use App\Services\BudgetRoleService;
use App\Services\DashboardService;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    public function test_get_all_branches(): void
    {
        $all = DashboardService::getAllBranches();
        $tlph = DashboardService::getTlphBranches();

        $this->assertNotEmpty($all);
        $this->assertSame($tlph, $all);

        $map = array_column($all, 'name', 'code');
        $this->assertArrayHasKey('HO', $map);
        $this->assertArrayHasKey('PM', $map);
        $this->assertArrayHasKey('R5', $map);
        $this->assertArrayHasKey('AP', $map);
        $this->assertArrayHasKey('BN', $map);
        $this->assertArrayHasKey('TK', $map);
        $this->assertSame('ทองหล่อฉลองภูเก็ต สาขาเกาะแก้ว', $map['TK']);
    }

    public function test_get_tlph_branches(): void
    {
        $tlph = DashboardService::getTlphBranches();
        $this->assertNotEmpty($tlph);
        $codes = array_column($tlph, 'code');
        $this->assertContains('PM', $codes);
        $this->assertContains('R5', $codes);
    }

    public function test_get_dashboard_budget_years(): void
    {
        $years = DashboardService::getDashboardBudgetYears();
        $this->assertNotEmpty($years);
        $activeYear = (int) SystemSetting::current()->active_budget_year;
        $this->assertContains($activeYear, $years);
    }

    public function test_pnl_summary_constants(): void
    {
        $this->assertContains('FH101', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH2', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH3', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH1-H3', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('SP-B', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('H6', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('H8', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH8', DashboardService::PNL_SUMMARY_CODES);
    }
}
