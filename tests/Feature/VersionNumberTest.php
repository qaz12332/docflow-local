<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 版本号防漏机制：版本号存在、格式正确，且与 VERSION-CHANGELOG.md 的记录一致。
 */
class VersionNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_版本号为5_3_0(): void
    {
        $this->assertSame('5.12.0', (string) config('version.app'));
        $this->assertSame('2026-12-21', (string) config('version.released_at'));
    }

    public function test_版本号格式正确且与变更记录一致(): void
    {
        $version = (string) config('version.app');
        $releasedAt = (string) config('version.released_at');

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        $this->assertSame('5.12.0', $version);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $releasedAt);
        $this->assertSame('2026-12-21', $releasedAt);

        $changelog = (string) file_get_contents(base_path('VERSION-CHANGELOG.md'));
        $this->assertStringContainsString('- v' . $version . ' (' . $releasedAt . ')', $changelog);
        $this->assertMatchesRegularExpression(
            '/^## 变更记录\s*\n\s*\n- v' . preg_quote($version, '/') . ' \(' . preg_quote($releasedAt, '/') . '\)/m',
            $changelog
        );
        $this->assertStringContainsString('每次改代码必须', $changelog);
        $this->assertStringContainsString('修订号', $changelog);
        $this->assertStringContainsString('次版本', $changelog);
    }

    public function test_侧边栏底部显示当前版本号(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('v' . config('version.app'), false);
    }
}
