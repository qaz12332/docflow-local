<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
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

class SettlementAndDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_由销售订单一键生成送货单且幂等(): void
    {
        $customer = Customer::create(['name' => '送货客户']);
        $order = Order::create([
            'order_no' => 'XS-2026-9001',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-08-01',
            'total_amount' => '100.00',
        ]);
        $order->items()->createMany([
            ['product_name' => '镀液A', 'spec' => '20L', 'qty' => 2, 'unit' => '桶', 'unit_price' => '40.00', 'subtotal' => '80.00', 'remark' => '备注1'],
            ['product_name' => '镀液B', 'spec' => '10L', 'qty' => 1, 'unit' => '桶', 'unit_price' => '20.00', 'subtotal' => '20.00', 'remark' => ''],
        ]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('generateDelivery');

        $delivery = Document::where('type', 'delivery')->where('order_id', $order->id)->first();
        $this->assertNotNull($delivery);
        $this->assertEquals($customer->id, $delivery->customer_id);
        $this->assertCount(2, $delivery->data['items']);
        $this->assertEquals('镀液A', $delivery->data['items'][0]['name']);
        $this->assertEquals('送货客户', $delivery->data['customer_name']);

        // 幂等：再次点击只跳已有，不新建第二张送货单
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('generateDelivery');
        $this->assertEquals(1, Document::where('type', 'delivery')->where('order_id', $order->id)->count());
    }

    public function test_对账单标记已结款推进订单并自动入账(): void
    {
        $customer = Customer::create(['name' => '结款客户']);
        $order = Order::create([
            'order_no' => 'XS-2026-9002',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'reconcile_date' => '2026-08-05',
            'total_amount' => '300.00',
        ]);
        $order->items()->create([
            'product_name' => '产品X', 'qty' => 3, 'unit' => '件', 'unit_price' => '100.00', 'subtotal' => '300.00',
        ]);

        $statement = Document::create([
            'type' => 'statement',
            'doc_no' => 'YD-2026-9001',
            'title' => '对账单 YD-2026-9001',
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-05',
            'data' => [
                'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
                'items' => [['order_no' => 'XS-2026-9002', 'name' => '产品X', 'qty' => 3, 'amount' => '300.00']],
            ],
        ]);

        $this->assertEquals(0, SalesRecord::count());

        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])
            ->call('settleStatement');

        $order->refresh();
        $this->assertEquals(Order::STATUS_SETTLED, $order->status);
        $this->assertNotNull($order->settle_date);
        $this->assertEquals(1, SalesRecord::count());
        $sr = SalesRecord::first();
        $this->assertEquals($order->id, $sr->order_id);
        $this->assertEquals(300.00, (float) $sr->amount);

        // 幂等：重复结款不重复入账
        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])
            ->call('settleStatement');
        $this->assertEquals(1, SalesRecord::count());
    }

    public function test_订单退回已结款反向冲账_销售(): void
    {
        $customer = Customer::create(['name' => '冲账销售']);
        $order = Order::create([
            'order_no' => 'XS-2026-9101',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'total_amount' => '120.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '120', 'subtotal' => '120']);

        $cmp = new Orders();
        $cmp->advance($order->id); // reconciled -> settled + 入账
        $this->assertEquals(1, SalesRecord::count());

        $cmp->revoke($order->id); // settled -> reconciled + 反向冲账
        $order->refresh();
        $this->assertEquals(Order::STATUS_RECONCILED, $order->status);
        $this->assertEquals(0, SalesRecord::count(), '退回后销售记录应被冲销');
    }

    public function test_订单退回已结款回减库存_采购(): void
    {
        $customer = Customer::create(['name' => '冲账采购']);
        $inv = Inventory::create(['product_name' => '原料Z', 'qty' => 10, 'unit' => 'kg']);

        $order = Order::create([
            'order_no' => 'CG-2026-9101',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'total_amount' => '50.00',
        ]);
        $order->items()->create(['product_name' => '原料Z', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50']);

        $cmp = new Orders();
        $cmp->advance($order->id); // settled + 入账 + 库存 10+5=15
        $inv->refresh();
        $this->assertEquals(15, (float) $inv->qty);
        $this->assertEquals(1, PurchaseRecord::count());

        $cmp->revoke($order->id); // 反向冲账：库存回减 + 采购记录删除
        $inv->refresh();
        $this->assertEquals(10, (float) $inv->qty, '退回后库存应回减');
        $this->assertEquals(0, PurchaseRecord::count());
        $order->refresh();
        $this->assertEquals(Order::STATUS_RECONCILED, $order->status);
    }

    public function test_对账单保存写入reconcile_date(): void
    {
        $customer = Customer::create(['name' => '对账日期']);
        $order = Order::create([
            'order_no' => 'XS-2026-9102',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_SHIPPED,
            'order_date' => '2026-08-01',
            'total_amount' => '80.00',
        ]);
        $order->items()->create(['product_name' => 'A', 'qty' => 1, 'unit' => '件', 'unit_price' => '80', 'subtotal' => '80']);

        $statement = Document::create([
            'type' => 'statement',
            'doc_no' => 'YD-2026-9101',
            'title' => '对账单 YD-2026-9101',
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-10',
            'data' => [
                'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
                'items' => [['order_no' => 'XS-2026-9102', 'name' => 'A', 'qty' => 1, 'amount' => '80.00']],
            ],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])
            ->call('save');

        $order->refresh();
        $this->assertEquals(Order::STATUS_RECONCILED, $order->status);
        $this->assertNotNull($order->reconcile_date, '对账单保存应写入对账日期');
    }

    public function test_orders_advance_推进到已结款时仍入账(): void
    {
        $customer = Customer::create(['name' => '推进客户']);
        $order = Order::create([
            'order_no' => 'XS-2026-9003',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'reconcile_date' => '2026-08-05',
            'total_amount' => '120.00',
        ]);
        $order->items()->create([
            'product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '120', 'subtotal' => '120',
        ]);

        $this->assertEquals(0, SalesRecord::count());

        $cmp = new Orders();
        $cmp->advance($order->id);

        $order->refresh();
        $this->assertEquals(Order::STATUS_SETTLED, $order->status);
        $this->assertEquals(1, SalesRecord::count());
    }

    public function test_order_postToLedger_未结款跳过_已结款幂等(): void
    {
        $customer = Customer::create(['name' => '模型客户']);
        $order = Order::create([
            'order_no' => 'XS-2026-9004',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'total_amount' => '200.00',
        ]);
        $order->items()->create([
            'product_name' => 'Q', 'qty' => 2, 'unit' => '件', 'unit_price' => '100', 'subtotal' => '200',
        ]);

        // 未结款：不入账
        $order->postToLedger();
        $this->assertEquals(0, SalesRecord::count());

        // 结款后入账，且重复调用不重复
        $order->status = Order::STATUS_SETTLED;
        $order->settle_date = now();
        $order->postToLedger();
        $this->assertEquals(1, SalesRecord::count());
        $order->postToLedger();
        $this->assertEquals(1, SalesRecord::count());
    }

    public function test_已结款销售订单不可直接删除_保留并计入收入(): void
    {
        $customer = Customer::create(['name' => '删除销售']);
        $order = Order::create([
            'order_no' => 'XS-2026-9201',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'total_amount' => '150.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '150', 'subtotal' => '150']);

        $cmp = new Orders();
        $cmp->advance($order->id); // settled + 入账
        $this->assertEquals(1, SalesRecord::count());

        // 已结款订单删除应被拦截：订单保留在系统、收入记录继续保留并计入收入（不丢失审计轨迹）
        $cmp->delete($order->id);
        $this->assertEquals(1, SalesRecord::count(), '已结款订单删除应被拦截，收入记录保留');
        $this->assertEquals(1, Order::where('order_no', 'XS-2026-9201')->count(), '已结款订单应保留在系统中');
    }

    public function test_已结款采购订单不可直接删除_库存与记录保留(): void
    {
        $customer = Customer::create(['name' => '删除采购']);
        $inv = Inventory::create(['product_name' => '原料W', 'qty' => 10, 'unit' => 'kg']);

        $order = Order::create([
            'order_no' => 'CG-2026-9201',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01',
            'total_amount' => '60.00',
        ]);
        $order->items()->create(['product_name' => '原料W', 'qty' => 6, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '60']);

        $cmp = new Orders();
        $cmp->advance($order->id); // settled + 入库 10+6=16
        $inv->refresh();
        $this->assertEquals(16, (float) $inv->qty);
        $this->assertEquals(1, PurchaseRecord::count());

        // 删除应被拦截：库存与采购记录保留（要作废请先「退回」冲账）
        $cmp->delete($order->id);
        $inv->refresh();
        $this->assertEquals(16, (float) $inv->qty, '已结款采购订单删除应被拦截，库存保留');
        $this->assertEquals(1, PurchaseRecord::count(), '已结款采购订单删除应被拦截，采购记录保留');
        $this->assertEquals(1, Order::where('order_no', 'CG-2026-9201')->count());
    }

    public function test_已结款订单不允许在表单直接修改(): void
    {
        $customer = Customer::create(['name' => '锁定客户']);
        $order = Order::create([
            'order_no' => 'XS-2026-9202',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_SETTLED,
            'order_date' => '2026-08-01',
            'settle_date' => '2026-08-05',
            'total_amount' => '200.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 2, 'unit' => '件', 'unit_price' => '100', 'subtotal' => '200']);

        // 直接改金额保存应被拦截，订单总额不变、仍保持已结款
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('items.0.unit_price', '999')
            ->set('total_amount_display', '1998.00')
            ->call('save')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertEquals(Order::STATUS_SETTLED, $order->status);
        $this->assertEquals(200.00, (float) $order->total_amount, '已结款订单金额不应被直接修改');
    }
}
