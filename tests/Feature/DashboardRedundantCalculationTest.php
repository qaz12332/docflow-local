<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v3.1.1：首页冗余计算清理回归锁。
 *
 * 红线：只删视图完全不用的变量；视图实际使用的公司、本月收支、趋势、
 * 经营分析、应收 Listing 与库存预警计算必须原样保留，首页功能零回归。
 */
class DashboardRedundantCalculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_视图数据只保留使用中的变量且冗余变量不再传入(): void
    {
        $dash = Livewire::test(Dashboard::class);

        // 仍在使用的变量必须一个不少
        $dash->assertViewHas('company')
            ->assertViewHas('stats')
            ->assertViewHas('trend')
            ->assertViewHas('analytics')
            ->assertViewHas('receivables')
            ->assertViewHas('arTodoCount')
            ->assertViewMissing('modules')
            ->assertViewMissing('pendingOrders');

        // 本月收支（及无额外查询的毛利减法）保留，8 个未用指标全部移除
        $this->assertSame(
            ['incomeMonth', 'costMonth', 'profitMonth'],
            array_keys($dash->viewData('stats'))
        );

        $this->assertSame(
            ['labels', 'income', 'cost', 'profit', 'lastProfit'],
            array_keys($dash->viewData('trend'))
        );
        $this->assertCount(6, $dash->viewData('trend')['labels']);

        foreach ([
            'custTotal', 'topCustomers', 'prodMargin', 'prodTotal',
            'arBuckets', 'arTotal', 'receivables', 'arTodoCount', 'inventory',
        ] as $key) {
            $this->assertArrayHasKey($key, $dash->viewData('analytics'), "经营分析不得缺：{$key}");
        }
    }

    public function test_首页渲染不再发起视图未使用的查询(): void
    {
        $customer = Customer::create(['name' => '应收客户']);
        Order::create([
            'order_no' => 'XS-311-01',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => now()->subDays(45)->toDateString(),
            'reconcile_date' => now()->subDays(45)->toDateString(),
            'total_amount' => '888.00',
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $dash = Livewire::test(Dashboard::class);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $hasQuery = static function (string $pattern) use ($queries): bool {
            foreach ($queries as $sql) {
                if (preg_match($pattern, (string) $sql) === 1) {
                    return true;
                }
            }

            return false;
        };

        // 已删除的查询模式：待办订单、客户/单据计数、7 日内到期报价、历史全量收支
        $removed = [
            '未结款订单 pendingOrders 查询' => '/from\s+"orders"[\s\S]*order by "id" desc limit 6/i',
            '客户数统计' => '/select count\(\*\) as aggregate from "customers"/i',
            '单据数统计' => '/select count\(\*\) as aggregate from "documents"/i',
            '即将到期报价统计' => '/from "documents" where "type" = \? and "valid_until" is not null/i',
            '历史全量收入统计' => '/^select sum\("amount"\) as aggregate from "sales_records"$/i',
            '历史全量成本统计' => '/^select sum\("total"\) as aggregate from "purchase_records"$/i',
        ];
        foreach ($removed as $name => $pattern) {
            $this->assertFalse($hasQuery($pattern), "不应再发起：{$name}");
        }

        // 仍在使用的计算查询必须保留：本月收支、应收账龄、库存预警
        $this->assertTrue($hasQuery('/select sum\("amount"\) as aggregate from "sales_records" where "record_date" >= \?/i'));
        $this->assertTrue($hasQuery('/select sum\("total"\) as aggregate from "purchase_records" where "record_date" >= \?/i'));
        $this->assertTrue($hasQuery('/from "orders" where "type" = \? and "status" != \?/i'));
        $this->assertTrue($hasQuery('/from "inventories" order by "qty" asc limit 8/i'));

        // 应收与关键数字口径未变
        $this->assertEquals(888.0, $dash->viewData('analytics')['arTotal']);
        $this->assertSame(1, $dash->viewData('arTodoCount'));
        $this->assertSame(0.0, $dash->viewData('stats')['incomeMonth']);
        $this->assertSame(0.0, $dash->viewData('stats')['costMonth']);
    }

    public function test_本月收支与应收趋势数据清理前后保持一致(): void
    {
        $customer = Customer::create(['name' => '关键数字客户']);
        SalesRecord::create([
            'record_date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'amount' => '1234.56',
        ]);
        PurchaseRecord::create([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'supplier' => '原料商',
            'product_name' => '硫酸镍',
            'qty' => 2,
            'unit' => '包',
            'unit_price' => 100,
            'total' => '234.56',
        ]);
        Order::create([
            'order_no' => 'XS-311-02',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => now()->subDays(10)->toDateString(),
            'reconcile_date' => now()->subDays(10)->toDateString(),
            'total_amount' => '500.00',
        ]);

        $dash = Livewire::test(Dashboard::class);
        $stats = $dash->viewData('stats');
        $analytics = $dash->viewData('analytics');

        $this->assertEqualsWithDelta(1234.56, $stats['incomeMonth'], 0.001);
        $this->assertEqualsWithDelta(234.56, $stats['costMonth'], 0.001);
        $this->assertEqualsWithDelta(1000.0, $stats['profitMonth'], 0.001);
        $this->assertEqualsWithDelta(500.0, $analytics['arTotal'], 0.001);
        $this->assertSame(1, $analytics['arTodoCount']);
        $this->assertSame('关键数字客户', $analytics['receivables'][0]['name']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();
        foreach ([
            'id="welcome-banner"', 'id="today-todo"', 'id="key-numbers"',
            'id="quick-links"', 'id="stock-warning"', 'id="business-analysis"',
            '本月收入', '本月支出', '应收总额', '待办条数',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html, "首页功能不得回归：{$needle}");
        }
        $this->assertStringContainsString('¥1,235', $html);
        $this->assertStringContainsString('¥500', $html);
        $this->assertStringContainsString('关键数字客户', $html);
    }
}
