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
     * 锁定修复 2：从列表还原时，若所选备份不是有效 SQLite，必须拒绝，
     * 且不得覆盖实时数据库文件。
     * 注意：restoreBackup 操作的是真实 database.sqlite 文件路径，
     * 这里只验证「无效文件被拒绝、实时库未被改写」（不会破坏开发库）。
     */
    public function test_从列表还原会拒绝无效备份且不覆盖实时库(): void
    {
        $dbPath = config('database.connections.sqlite.database');
        $this->assertFileExists($dbPath, '开发库文件应存在');

        $mtimeBefore = filemtime($dbPath);

        // 放一个明显无效的「备份」到 backups 目录
        $dir = storage_path('backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $fake = $dir . '/bad_' . time() . '.sqlite';
        file_put_contents($fake, 'this is not a sqlite database');

        try {
            // 无效备份应被拒绝（不抛异常即可），且不得覆盖实时数据库文件
            Livewire::test(Settings::class)
                ->call('restoreBackup', basename($fake));
        } finally {
            @unlink($fake);
        }

        clearstatcache();
        $this->assertEquals(
            $mtimeBefore,
            filemtime($dbPath),
            '无效备份被拒绝后，实时数据库文件不应被覆盖（mtime 不变）'
        );
    }
}
