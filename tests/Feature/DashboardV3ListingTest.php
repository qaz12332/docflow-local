<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v3.0.0：首页概览大幅瘦身（三层结构）+ 按客户汇总的应收账款 Listing 回归锁。
 *
 * 关键约束：账龄四档与未结款口径沿用 Dashboard 原有实现，排序只在内存完成、零写库。
 */
class DashboardV3ListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_首页只保留三层结构且旧大块内容全部移除(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        // 三层：今日待办 / 4 个关键数字 / 5 个常用入口
        foreach ([
            '今日待办', '本月收入', '本月支出', '应收总额', '待办条数', '常用入口',
            '记一笔支出', '新建报价', '新建客户', '传资料', '查库存',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html, "首页应保留：{$needle}");
        }

        // v3.1.0 只恢复横幅 / 库存预警 / 折叠分析区；v2.x 的模块大卡与旧账龄块仍不上首页
        foreach ([
            '应收账龄', '功能模块', '模块一～五已上线',
        ] as $gone) {
            $this->assertStringNotContainsString($gone, $html, "首页不应再渲染：{$gone}");
        }

        // 三层核心顺序不变，横幅在最前，新增区块都在三层之后
        $positions = [
            strpos($html, 'id="welcome-banner"'),
            strpos($html, 'id="today-todo"'),
            strpos($html, 'id="key-numbers"'),
            strpos($html, 'id="quick-links"'),
            strpos($html, 'id="stock-warning"'),
            strpos($html, 'id="business-analysis"'),
        ];
        foreach ($positions as $position) {
            $this->assertNotFalse($position);
        }
        $this->assertSame($positions, array_values(array_unique($positions)));
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);

        $this->assertStringContainsString('今天没有需要催款的客户', $html);
    }

    public function test_五个常用入口指向现有路由且均可访问(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString(route('ledger.index'), $html);
        $this->assertStringContainsString(route('documents.create', 'quotation'), $html);
        $this->assertStringContainsString(route('customers.create'), $html);
        $this->assertStringContainsString(route('files.index'), $html);
        $this->assertStringContainsString(route('ledger.index') . '#section-stock', $html);

        $this->get(route('ledger.index'))->assertOk();
        // v5.11.0：新建入口会先建空白草稿再 302 到编辑页（跟随后编辑页 200）
        $this->followingRedirects()->get(route('documents.create', 'quotation'))->assertOk();
        $this->get(route('customers.create'))->assertOk();
        $this->get(route('files.index'))->assertOk();
    }

    public function test_应收按客户汇总账龄口径一致且排序切换不写库(): void
    {
        $a = Customer::create(['name' => '甲客户']);
        $b = Customer::create(['name' => '乙客户']);
        $c = Customer::create(['name' => '丙客户']);

        $this->makeOrder('XS-3-01', $a->id, 200, '1000.00');
        $date45 = $this->makeOrder('XS-3-02', $a->id, 45, '250.00');
        $this->makeOrder('XS-3-03', $b->id, 10, '500.00');
        $this->makeOrder('XS-3-04', $c->id, 70, '100.00');
        // 已结款与采购订单不得进入应收
        $this->makeOrder('XS-3-05', $a->id, 300, '9999.00', Order::STATUS_SETTLED);
        $this->makeOrder('CG-3-01', $a->id, 300, '8888.00', Order::STATUS_DRAFT, Order::TYPE_PURCHASE);

        $ordersBefore = Order::count();
        $customersBefore = Customer::count();

        $dash = Livewire::test(Dashboard::class);
        $analytics = $dash->get('analytics');

        // 总额 / 待办条数 / 四档账龄与原有口径一致
        $this->assertEquals(1850.0, $analytics['arTotal']);
        $this->assertSame(3, $analytics['arTodoCount']);
        $this->assertEquals(500.0, $analytics['arBuckets'][0]['amount']);
        $this->assertEquals(250.0, $analytics['arBuckets'][1]['amount']);
        $this->assertEquals(100.0, $analytics['arBuckets'][2]['amount']);
        $this->assertEquals(1000.0, $analytics['arBuckets'][3]['amount']);

        // 默认按账龄久→短：甲(约200天) → 丙(70天) → 乙(10天)
        $this->assertSame(['甲客户', '丙客户', '乙客户'], array_column($analytics['receivables'], 'name'));
        $first = $analytics['receivables'][0];
        $this->assertEquals(1250.0, $first['amount'], '同一客户多笔欠款应合并');
        $this->assertGreaterThan(190, $first['days']);
        $this->assertSame('90天以上', $first['bucket']);
        $this->assertSame($date45, $first['last_date'], '最近一笔应取日期最新的一单');
        $this->assertSame(route('customers.show', $a->id), $first['url']);

        $html = $dash->html();
        $this->assertStringContainsString(route('customers.show', $a->id), $html);
        $this->assertStringContainsString('90天以上', $html);
        $namePos = strpos($html, '甲客户');
        $this->assertNotFalse($namePos);
        $this->assertStringContainsString('text-rose-600', substr($html, $namePos, 600), '90 天以上欠款应红字标注');

        // 切金额大→小：甲(1250) → 乙(500) → 丙(100)
        $dash->call('setArSort', 'amount')->assertSet('arSort', 'amount');
        $byAmount = $dash->get('analytics')['receivables'];
        $this->assertSame(['甲客户', '乙客户', '丙客户'], array_column($byAmount, 'name'));
        $this->assertStringContainsString('wire:click="setArSort(\'amount\')"', $dash->html());

        // 非法排序值回落，且不产生任何写库
        $dash->call('setArSort', 'bogus')->assertSet('arSort', 'aging');
        $this->assertSame(['甲客户', '丙客户', '乙客户'], array_column($dash->get('analytics')['receivables'], 'name'));
        $this->assertSame($ordersBefore, Order::count());
        $this->assertSame($customersBefore, Customer::count());
        $this->assertFalse(Schema::hasColumn('orders', 'ar_sort'), '排序状态不得落库');
    }

    public function test_无客户未结款订单归入未知客户并跳订单页(): void
    {
        $this->makeOrder('XS-3-99', null, 120, '300.00');

        $dash = Livewire::test(Dashboard::class);
        $rows = $dash->get('analytics')['receivables'];

        $this->assertCount(1, $rows);
        $this->assertSame('未知客户', $rows[0]['name']);
        $this->assertSame(Order::STATUS_RECONCILED, Order::first()->status);
        $this->assertSame('90天以上', $rows[0]['bucket']);
        $this->assertSame(route('orders.edit', Order::first()->id), $rows[0]['url']);
        $this->assertStringContainsString('text-rose-600', $dash->html());
    }

    /**
     * 造一笔未结款订单（默认已对账销售单），order_date / reconcile_date 同日起算。
     */
    private function makeOrder(
        string $orderNo,
        ?int $customerId,
        int $daysAgo,
        string $amount,
        string $status = Order::STATUS_RECONCILED,
        string $type = Order::TYPE_SALE
    ): string {
        $date = now()->subDays($daysAgo)->format('Y-m-d');
        Order::create([
            'order_no' => $orderNo,
            'customer_id' => $customerId,
            'type' => $type,
            'status' => $status,
            'order_date' => $date,
            'reconcile_date' => $date,
            'total_amount' => $amount,
        ]);

        return $date;
    }
}
