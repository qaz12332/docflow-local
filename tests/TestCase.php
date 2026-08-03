<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * 统一默认登录态：所有继承 Tests\TestCase 的测试自动 actingAs 一个管理员。
     *
     * 这样加 auth 中间件后，存量 14 处 $this->get() 不会 302，103 个测试基线不用改。
     * tests/Unit/ExampleTest 继承的是 PHPUnit\Framework\TestCase，不受影响。
     * BackupTest 用 DatabaseMigrations（VACUUM INTO 不能在事务内执行），同样需要默认登录态。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $traits = class_uses_recursive(static::class);
        if (in_array(RefreshDatabase::class, $traits, true) || in_array(DatabaseMigrations::class, $traits, true)) {
            $this->actingAs(User::factory()->create(['is_admin' => true]));
        }
    }
}
