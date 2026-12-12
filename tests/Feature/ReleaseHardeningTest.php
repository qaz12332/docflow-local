<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\DocumentForm;
use App\Livewire\Files;
use App\Livewire\FinancialReport;
use App\Livewire\Ledger;
use App\Livewire\OrderForm;
use App\Livewire\Orders;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v1.0 发布前健壮性修复的回归锁。
 * 每一项对应体检报告中的一个缺陷，确保"静默逻辑错误"不会复发。
 */
class ReleaseHardeningTest extends TestCase
{
    use RefreshDatabase;

    /** 🔴 严重-1：应收账龄符号错误（旧账应落 90+ 天桶，而非全进 0-30） */
    public function test_应收账龄符号_旧账归90天以上(): void
    {
        $customer = Customer::create(['name' => '账龄客户']);
        Order::create([
            'order_no'            => 'XS-2026-7700',
            'customer_id'         => $customer->id,
            'type'                => Order::TYPE_SALE,
            'status'              => Order::STATUS_RECONCILED,
            'order_date'          => now()->subDays(210)->format('Y-m-d'),
            'reconcile_date'      => now()->subDays(200)->format('Y-m-d'),
            'total_amount'        => '1500.00',
        ]);

        $analytics = Livewire::test(Dashboard::class)->get('analytics');

        $this->assertEquals(1500.0, $analytics['arBuckets'][3]['amount'], '200 天前的应收应落在 90 天以上桶');
        $this->assertEquals(0.0, $analytics['arBuckets'][0]['amount'], '0-30 天桶不应包含旧账');
        $this->assertEquals(1500.0, $analytics['arTotal']);
    }

    /** 🔴 严重-1：台账逾期天数符号错误（旧账不应显示 0 天） */
    public function test_逾期天数符号_旧账不为0天(): void
    {
        $customer = Customer::create(['name' => '逾期客户']);
        Order::create([
            'order_no'       => 'XS-2026-7700B',
            'customer_id'    => $customer->id,
            'type'           => Order::TYPE_SALE,
            'status'         => Order::STATUS_RECONCILED,
            'order_date'     => now()->subDays(200)->format('Y-m-d'),
            'reconcile_date' => now()->subDays(200)->format('Y-m-d'),
            'total_amount'   => '800.00',
        ]);

        // 唯一应收是一笔 200 天前的单，修复后应为正天数（约 199~200 天）而非「0 天」。
        // 注意：不能用 assertDontSee('0 天')——它是子串匹配，天数以 0 结尾（如 "200 天"）
        // 会误伤（"200 天" 内含 "0 天"），导致该测试随日期在红绿间抖动。
        $expected = (int) round(now()->subDays(200)->startOfDay()->diffInDays(now()));
        // v1.5.0 R3：应收账龄移到财务报表页展示，断言口径逐字不变。
        Livewire::test(FinancialReport::class)
            ->assertSee('XS-2026-7700B')
            ->assertSee("{$expected} 天");
    }

    /** 🔴 严重-2：新建订单未保存时点「生成送货单」不再 500 */
    public function test_新建订单未保存点生成送货单不崩溃(): void
    {
        Livewire::test(OrderForm::class)
            ->call('generateDelivery')
            ->assertHasErrors('orderId');

        // 不应产生任何送货单
        $this->assertEquals(0, Document::where('type', 'delivery')->count());
    }

    /** 🔴 严重-3：非合同/送货单类型不应生成空订单 */
    public function test_非合同送货单不能生成订单(): void
    {
        $doc = Document::create([
            'type'       => 'pds',
            'doc_no'     => 'PDS-H-1',
            'title'      => '产品说明书',
            'issued_date' => '2026-08-01',
            'data'       => [],
        ]);

        $before = Order::count();
        Livewire::test(Files::class)->call('createOrderFromDoc', $doc->id);

        $this->assertEquals($before, Order::count(), '说明书等非成交文档不应生成订单');
    }

    /** 🔴 严重-4：对账单结款不误结同号采购单、不误入账 */
    public function test_对账单结款不误结采购单(): void
    {
        $customer = Customer::create(['name' => '同号客户']);
        $sale = Order::create([
            'order_no'       => 'XS-2026-7701',
            'customer_id'    => $customer->id,
            'type'           => Order::TYPE_SALE,
            'status'         => Order::STATUS_RECONCILED,
            'order_date'     => '2026-08-01',
            'reconcile_date' => '2026-08-05',
            'total_amount'   => '300.00',
        ]);
        $sale->items()->create(['product_name' => '产品X', 'qty' => 3, 'unit' => '件', 'unit_price' => '100', 'subtotal' => '300']);

        // 同号采购单：若结款不过滤类型，会被一并置 settled 并虚增库存
        $purchase = Order::create([
            'order_no'     => 'XS-2026-7701',
            'customer_id'  => $customer->id,
            'type'         => Order::TYPE_PURCHASE,
            'status'       => Order::STATUS_RECONCILED,
            'order_date'   => '2026-08-01',
            'total_amount' => '50.00',
        ]);
        $purchase->items()->create(['product_name' => '原料Y', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50']);

        $statement = Document::create([
            'type'         => 'statement',
            'doc_no'       => 'YD-2026-7701',
            'title'        => '对账单',
            'customer_id'  => $customer->id,
            'issued_date'  => '2026-08-05',
            'data'         => [
                'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
                'items' => [['order_no' => 'XS-2026-7701', 'name' => '产品X', 'qty' => 3, 'amount' => '300.00']],
            ],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])
            ->call('settleStatement');

        $sale->refresh();
        $purchase->refresh();
        $this->assertEquals(Order::STATUS_SETTLED, $sale->status, '销售单应被结款');
        $this->assertEquals(Order::STATUS_RECONCILED, $purchase->status, '同号采购单不应被误结款');
        $this->assertEquals(0, PurchaseRecord::count(), '不应产生采购记录');
        $this->assertEquals(0, Inventory::where('product_name', '原料Y')->count(), '不应误入库');
    }

    /** 🟠 高-1：手工删支出后再退回，库存不重复扣减 */
    public function test_库存不重复扣减_手工删支出后退回(): void
    {
        $inv = Inventory::create(['product_name' => '原料R', 'qty' => 50, 'unit' => 'kg']);

        $order = Order::create([
            'order_no'     => 'CG-2026-7702',
            'customer_id'  => null,
            'type'         => Order::TYPE_PURCHASE,
            'status'       => Order::STATUS_RECONCILED,
            'order_date'   => '2026-08-01',
            'total_amount' => '50.00',
        ]);
        $order->items()->create(['product_name' => '原料R', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50']);

        $orders = new Orders();
        $orders->advance($order->id);          // 入库 +5 → 55
        $inv->refresh();
        $this->assertEquals(55, (float) $inv->qty);

        // 用户在台账手工删除该笔支出（删记录 + 回滚库存）→ 50
        $pr = PurchaseRecord::first();
        (new Ledger())->deleteExpense($pr->id);
        $inv->refresh();
        $this->assertEquals(50, (float) $inv->qty);

        // 订单退回冲销：PurchaseRecord 已删，不应再扣库存
        $orders->revoke($order->id);
        $inv->refresh();
        $this->assertEquals(50, (float) $inv->qty, '退回冲销不应重复扣减库存');
    }

    /** 🟠 高-2：订单表单不能直接改成「已结款」绕过入账 */
    public function test_订单表单不能直接置已结款(): void
    {
        $order = Order::create([
            'order_no'     => 'XS-2026-7703',
            'customer_id'  => null,
            'type'         => Order::TYPE_SALE,
            'status'       => Order::STATUS_DRAFT,
            'order_date'   => '2026-08-01',
            'total_amount' => '100.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '100', 'subtotal' => '100']);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('status', Order::STATUS_SETTLED)
            ->call('save')
            ->assertHasErrors('status');

        $order->refresh();
        $this->assertNotEquals(Order::STATUS_SETTLED, $order->status, '不应直接置为已结款');
        $this->assertEquals(0, SalesRecord::count(), '绕过入账不应产生收入记录');
    }

    /** 🟡 中-2：订单退回草稿应清空 delivery_date */
    public function test_订单退回草稿清空delivery_date(): void
    {
        $order = Order::create([
            'order_no'      => 'XS-2026-7704',
            'customer_id'   => null,
            'type'          => Order::TYPE_SALE,
            'status'        => Order::STATUS_SHIPPED,
            'order_date'    => '2026-08-01',
            'delivery_date' => '2026-08-02',
            'total_amount'  => '100.00',
        ]);

        (new Orders())->revoke($order->id); // shipped → draft

        $order->refresh();
        $this->assertEquals(Order::STATUS_DRAFT, $order->status);
        $this->assertNull($order->delivery_date, '退回草稿应清空 delivery_date');
    }

    /** 🟡 中-3：生成订单应使用表单内存中的最新明细（未保存的编辑不丢失） */
    public function test_生成订单使用内存最新明细(): void
    {
        $customer = Customer::create(['name' => '生成内存客户']);
        $doc = Document::create([
            'type'         => 'contract',
            'doc_no'       => 'C-MEM-1',
            'title'        => '合同',
            'customer_id'  => $customer->id,
            'issued_date'  => '2026-08-01',
            'data'         => [
                'items' => [['name' => '旧产品', 'spec' => '1', 'qty' => '1', 'unit' => '件', 'price' => '10', 'amount' => '10']],
            ],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $doc->id])
            ->set('data.items.0.name', '新产品改名')
            ->call('generateOrderFromContract');

        $order = Order::where('source_document_id', $doc->id)->first();
        $this->assertNotNull($order);
        $this->assertEquals('新产品改名', $order->items->first()->product_name, '生成订单应使用表单内存中的最新明细');
    }

    /** 🟡 中-4：财务报表月份输入非法不 500 */
    public function test_财务报表月份非法输入防御(): void
    {
        Livewire::test(FinancialReport::class)
            ->set('yearMonth', 'abc')
            ->call('applyMonth')
            ->assertHasErrors('yearMonth');
    }

    /** 🔵 低-1：空产品名明细不建空白库存行 */
    public function test_空产品名不建空白库存行(): void
    {
        $order = Order::create([
            'order_no'     => 'CG-2026-7705',
            'customer_id'  => null,
            'type'         => Order::TYPE_PURCHASE,
            'status'       => Order::STATUS_RECONCILED,
            'order_date'   => '2026-08-01',
            'total_amount' => '50.00',
        ]);
        $order->items()->create(['product_name' => '', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50']);

        (new Orders())->advance($order->id);

        $this->assertEquals(1, PurchaseRecord::count(), '采购记录仍应生成');
        $this->assertEquals(0, Inventory::where('product_name', '')->count(), '空名明细不应建库存行');
    }
}
