<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\Files;
use App\Livewire\OrderForm;
use App\Livewire\Orders;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.9.0：订单 / 送货单流程打磨。
 *
 * 1) 防重复建单：送货单已关联订单 → 不再显示「生成销售订单（已发货）」，服务端双重兜底（DocumentForm + Files）；
 * 2) 订单新增选填「客户单号」「客户订单日期」，列表显示并可搜索；
 * 3) 订单保存后停在详情页，按状态给下一步提示；已有送货单显示入口；
 * 4) 订单列表：销售草稿单且无送货单 → 「🚚 送货」一键生成（幂等）。
 */
class OrderFlowV59Test extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(string $name = '流程客户'): Customer
    {
        return Customer::create([
            'name' => $name,
            'address' => '惠州市仲恺高新区',
            'contact_name' => '吴先生',
            'phone' => '13400000000',
        ]);
    }

    private function makeSaleOrder(string $status, string $no, Customer $customer): Order
    {
        $order = Order::create([
            'order_no' => $no,
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => $status,
            'order_date' => '2026-12-01',
            'total_amount' => '100.00',
        ]);
        $order->items()->create([
            'product_name' => '镀液A', 'spec' => '20L', 'qty' => 2, 'unit' => '桶',
            'unit_price' => '50.00', 'subtotal' => '100.00', 'remark' => '备注1',
        ]);

        return $order;
    }

    /** 1) 订单保存客户单号/客户订单日期（新建 + 编辑）；留空允许。 */
    public function test_订单保存客户单号与客户订单日期(): void
    {
        $customer = $this->makeCustomer();

        Livewire::test(OrderForm::class)
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-2026-1001')
            ->set('customer_order_no', 'PO-2026-777')
            ->set('customer_order_date', '2026-11-30')
            ->call('save')
            ->assertHasNoErrors();

        $order = Order::where('order_no', 'XS-2026-1001')->firstOrFail();
        $this->assertSame('PO-2026-777', $order->customer_order_no);
        $this->assertEquals('2026-11-30', $order->customer_order_date?->format('Y-m-d'));

        // 编辑改两个字段
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('customer_order_no', 'PO-2026-888')
            ->set('customer_order_date', '2026-12-02')
            ->call('save')
            ->assertHasNoErrors();
        $order->refresh();
        $this->assertSame('PO-2026-888', $order->customer_order_no);
        $this->assertEquals('2026-12-02', $order->customer_order_date?->format('Y-m-d'));

        // 留空允许（清空后日期为 null、单号为空）
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('customer_order_no', '')
            ->set('customer_order_date', '')
            ->call('save')
            ->assertHasNoErrors();
        $order->refresh();
        $this->assertSame('', (string) $order->customer_order_no);
        $this->assertNull($order->customer_order_date);
    }

    /** 1b) 非法日期、客户单号超 60 校验报错。 */
    public function test_客户订单日期非法与客户单号超长校验报错(): void
    {
        Livewire::test(OrderForm::class)
            ->set('customer_order_no', str_repeat('A', 61))
            ->set('customer_order_date', 'not-a-date')
            ->call('save')
            ->assertHasErrors(['customer_order_no', 'customer_order_date']);
    }

    /** 2) 新建/编辑保存后都停在订单详情页（orders.edit），flash 含订单号。 */
    public function test_订单保存后停在详情页(): void
    {
        $customer = $this->makeCustomer();

        $component = Livewire::test(OrderForm::class)
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-2026-2001')
            ->call('save')
            ->assertHasNoErrors();

        $order = Order::where('order_no', 'XS-2026-2001')->firstOrFail();
        $component->assertRedirect(route('orders.edit', $order->id));
        $this->assertStringContainsString('XS-2026-2001', (string) session('notify'));

        // 编辑保存 → 仍停在同一详情页
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('orders.edit', $order->id));
    }

    /** 3) 订单列表显示客户单号；搜索客户单号可命中；空显示 —；空态 colspan=8。 */
    public function test_订单列表显示客户单号并可按客户单号搜索(): void
    {
        $customer = $this->makeCustomer('搜索客户');
        Order::create([
            'order_no' => 'XS-2026-3001', 'customer_order_no' => 'PO-KEHU-001',
            'customer_id' => $customer->id, 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        Order::create([
            'order_no' => 'XS-2026-3002', 'customer_order_no' => null,
            'customer_id' => $customer->id, 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-12-01', 'total_amount' => '20.00',
        ]);

        $component = Livewire::test(Orders::class)
            ->assertSee('客户单号')
            ->assertSee('PO-KEHU-001')
            ->assertSeeHtml('>—</td>');

        $component->set('search', 'PO-KEHU-001');
        $orders = $component->viewData('orders');
        $this->assertCount(1, $orders);
        $this->assertSame('XS-2026-3001', $orders->first()->order_no);

        // 搜不到时空态 colspan=8
        $empty = Livewire::test(Orders::class)->set('search', '绝不存在的关键字-zzz');
        $empty->assertSeeHtml('colspan="8"');
        $this->assertCount(0, $empty->viewData('orders'));
    }

    /** 4) 订单列表「🚚 送货」按钮只对销售草稿且无送货单的行显示。 */
    public function test_订单列表送货按钮只对销售草稿无送货单显示(): void
    {
        $customer = $this->makeCustomer();

        $saleDraft = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-4001', $customer);

        $html = Livewire::test(Orders::class)->html();
        $this->assertStringContainsString('wire:click="generateDelivery(' . $saleDraft->id . ')"', $html);
        $this->assertStringContainsString('🚚 送货', $html);

        // 销售草稿但已有送货单 → 不显示
        $saleWithDelivery = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-4002', $customer);
        Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-4002', 'title' => '送货单',
            'order_id' => $saleWithDelivery->id, 'issued_date' => '2026-12-01', 'data' => ['items' => []],
        ]);

        // 采购草稿 → 不显示
        $purchase = Order::create([
            'order_no' => 'CG-2026-4003', 'customer_id' => $customer->id, 'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_DRAFT, 'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);

        // 销售已发货 → 不显示
        $saleShipped = $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-4004', $customer);

        $html2 = Livewire::test(Orders::class)->html();
        $this->assertStringNotContainsString('wire:click="generateDelivery(' . $saleWithDelivery->id . ')"', $html2);
        $this->assertStringNotContainsString('wire:click="generateDelivery(' . $purchase->id . ')"', $html2);
        $this->assertStringNotContainsString('wire:click="generateDelivery(' . $saleShipped->id . ')"', $html2);
    }

    /** 5) Orders::generateDelivery 从草稿销售单生成 1 张送货单并跳 documents.edit；重复调用不新建；非草稿/采购不生成。 */
    public function test_订单列表一键送货生成送货单并幂等(): void
    {
        $customer = $this->makeCustomer('送货客户');
        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-5001', $customer);

        $component = Livewire::test(Orders::class)->call('generateDelivery', $order->id);

        $delivery = Document::where('type', 'delivery')->where('order_id', $order->id)->first();
        $this->assertNotNull($delivery, '应从草稿销售单生成送货单');
        $this->assertStringStartsWith('S-', $delivery->doc_no);
        $this->assertEquals(now()->format('Y-m-d'), $delivery->issued_date?->format('Y-m-d'));
        $this->assertEquals($customer->id, $delivery->customer_id);
        $this->assertCount(1, $delivery->data['items']);
        $this->assertEquals('镀液A', $delivery->data['items'][0]['name']);
        $this->assertStringContainsString('收货方应在收到货物后 24 小时内验收', $delivery->data['remark']);
        $this->assertSame($customer->name, $delivery->data['customer_name']);
        $component->assertRedirect(route('documents.edit', $delivery->id));

        // 幂等：重复调用不新建、跳已有
        Livewire::test(Orders::class)
            ->call('generateDelivery', $order->id)
            ->assertRedirect(route('documents.edit', $delivery->id));
        $this->assertSame(1, Document::where('type', 'delivery')->where('order_id', $order->id)->count());

        // 非草稿不生成
        $shipped = $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-5002', $customer);
        Livewire::test(Orders::class)->call('generateDelivery', $shipped->id);
        $this->assertSame(0, Document::where('order_id', $shipped->id)->count());

        // 采购单不生成
        $purchase = Order::create([
            'order_no' => 'CG-2026-5003', 'customer_id' => $customer->id, 'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_DRAFT, 'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        Livewire::test(Orders::class)->call('generateDelivery', $purchase->id);
        $this->assertSame(0, Document::where('order_id', $purchase->id)->count());
    }

    /** 6) 订单详情页：draft 无送货单有按钮+下一步；有送货单显示入口不显示按钮；各状态提示；采购不显示提示。 */
    public function test_订单详情页按状态提示下一步并显示送货单入口(): void
    {
        $customer = $this->makeCustomer();

        // draft 无送货单
        $draft = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-6001', $customer);
        $html = Livewire::test(OrderForm::class, ['id' => $draft->id])->html();
        $this->assertStringContainsString('🚚 生成送货单', $html);
        $this->assertStringContainsString('下一步', $html);

        // draft 已有送货单 → 无生成按钮，显示送货单入口
        $withDelivery = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-6002', $customer);
        $doc = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-6002', 'title' => '送货单',
            'order_id' => $withDelivery->id, 'issued_date' => '2026-12-01', 'data' => ['items' => []],
        ]);
        $html2 = Livewire::test(OrderForm::class, ['id' => $withDelivery->id])->html();
        $this->assertStringNotContainsString('wire:click="generateDelivery"', $html2);
        $this->assertStringContainsString('送货单 S-2026-6002 已生成', $html2);
        $this->assertStringContainsString(route('documents.edit', $doc->id), $html2);

        // shipped → 提示含「对账」
        $shipped = $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-6003', $customer);
        $shippedHtml = Livewire::test(OrderForm::class, ['id' => $shipped->id])->html();
        $this->assertStringContainsString('下一步', $shippedHtml);
        $this->assertStringContainsString('对账', $shippedHtml);

        // reconciled → 提示含「标记已结款」
        $reconciled = $this->makeSaleOrder(Order::STATUS_RECONCILED, 'XS-2026-6004', $customer);
        $this->assertStringContainsString('标记已结款', Livewire::test(OrderForm::class, ['id' => $reconciled->id])->html());

        // settled → 提示含「已完成」
        $settled = $this->makeSaleOrder(Order::STATUS_SETTLED, 'XS-2026-6005', $customer);
        $this->assertStringContainsString('已完成', Livewire::test(OrderForm::class, ['id' => $settled->id])->html());

        // 采购订单不显示 sale 的下一步提示
        $purchase = Order::create([
            'order_no' => 'CG-2026-6006', 'customer_id' => $customer->id, 'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_DRAFT, 'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        $this->assertStringNotContainsString('下一步', Livewire::test(OrderForm::class, ['id' => $purchase->id])->html());
    }

    /** 7) 送货单页：未关联 → 有生成订单按钮与提示；已关联 → 无按钮/无旧文案，显示已关联订单入口。 */
    public function test_送货单页已关联订单不显示生成订单按钮(): void
    {
        $customer = $this->makeCustomer();

        $unlinked = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-7001', 'title' => '送货单',
            'customer_id' => $customer->id, 'issued_date' => '2026-12-01',
            'data' => ['items' => [['name' => '镀液A', 'spec' => '20L', 'qty' => '1', 'unit' => '桶']]],
        ]);
        $html = Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $unlinked->id])->html();
        $this->assertStringContainsString('generateOrderFromDelivery', $html);
        $this->assertStringContainsString('还没关联订单', $html);

        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-7002', $customer);
        $linked = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-7003', 'title' => '送货单',
            'customer_id' => $customer->id, 'order_id' => $order->id, 'issued_date' => '2026-12-01',
            'data' => ['items' => [['name' => '镀液A', 'spec' => '20L', 'qty' => '1', 'unit' => '桶']]],
        ]);
        $html2 = Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $linked->id])->html();
        $this->assertStringNotContainsString('generateOrderFromDelivery', $html2);
        $this->assertStringNotContainsString('生成销售订单（已发货）', $html2);
        $this->assertStringContainsString('已关联订单', $html2);
        $this->assertStringContainsString(route('orders.edit', $order->id), $html2);
    }

    /** 8) 服务端兜底：已关联订单的送货单直接调用生成订单 → 不新建，跳已有订单（DocumentForm 与 Files 双通道）。 */
    public function test_已关联订单的送货单直接调用生成订单被兜底拦截(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-8001', $customer);
        $linked = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-8001', 'title' => '送货单',
            'customer_id' => $customer->id, 'order_id' => $order->id, 'issued_date' => '2026-12-01',
            'data' => ['items' => [['name' => '镀液X', 'spec' => '1L', 'qty' => '1', 'unit' => '桶']]],
        ]);

        $before = Order::count();

        // DocumentForm 侧
        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $linked->id])
            ->call('generateOrderFromDelivery')
            ->assertRedirect(route('orders.edit', $order->id));
        $this->assertSame($before, Order::count(), '已关联订单的送货单不应再新建订单');

        // Files 侧
        Livewire::test(Files::class)
            ->call('createOrderFromDoc', $linked->id)
            ->assertRedirect(route('orders.edit', $order->id));
        $this->assertSame($before, Order::count(), 'Files 入口同样不应重复建单');
    }
}
