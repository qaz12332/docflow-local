<?php

namespace Tests\Feature;

use App\Livewire\FinancialReport;
use App\Livewire\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsAndReportRobustnessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 锁定修复 1：公司设置的 seals 为 null 时，设置页不应 500。
     * （之前 $setting?->seals['finance'] 在 seals 为 null 时抛
     *  "Cannot use [] with null"，整页崩溃。）
     */
    public function test_设置页在公司seals为空时仍能渲染(): void
    {
        // 内存库无 company_settings 行 → mount 用 new CompanySetting()，seals 为 null
        Livewire::test(Settings::class)
            ->assertOk();
    }

    /**
     * 锁定修复 3：自定义区间「开始 > 结束」时，applyCustom 应自动交换，
     * 否则 SQL 查不到数据、报表空白。
     */
    public function test_自定义区间开始大于结束时自动纠正(): void
    {
        Livewire::test(FinancialReport::class)
            ->set('rangeMode', 'custom')
            ->set('from', '2026-12-31')
            ->set('to', '2026-01-01')
            ->call('applyCustom')
            ->assertSet('from', '2026-01-01')
            ->assertSet('to', '2026-12-31');
    }

    /**
     * 旧的列表还原入口已从设置页移除：还原统一走备份管理页 + RestoreService
     * 的整包 sha256 / manifest 校验与回滚点，设置页只保留跳转链接。
     */
    public function test_设置页不再提供旧的列表还原来覆盖实时库(): void
    {
        $component = Livewire::test(Settings::class)->assertOk();
        $html = (string) $component->html();

        $this->assertStringNotContainsString('wire:click="restoreBackup', $html);
        $this->assertStringNotContainsString('wire:click="uploadBackup"', $html);
        $this->assertStringContainsString(route('backups.index'), $html);
    }
}
