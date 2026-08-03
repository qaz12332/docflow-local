<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\Files;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 送货单 → 一键生成销售订单：状态应为「已发货」，且送货单自动关联到该订单。
 * 与合同（生成草稿订单）对称，补充此前未覆盖的文档侧盲区。
 */
class DeliveryGeneratesOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_由送货单一键生成销售订单_状态已发货并关联(): void
    {
        $customer = Customer::create(['name' => '送货客户', 'address' => '惠州', 'contact_name' => '吴', 'phone' => '134']);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'D-2026-7701', 'title' => '送货单 D-2026-7701',
            'customer_id' => $customer->id, 'issued_date' => '2026-08-10',
            'data' => [
                'customer_name' => '送货客户', 'customer_address' => '惠州',
                'items' => [['name' => '镀液C', 'spec' => '20L', 'qty' => '4', 'unit' => '桶']],
            ],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->call('generateOrderFromDelivery');

        $order = Order::where('source_document_id', $delivery->id)->first();
        $this->assertNotNull($order, '应生成销售订单');
        $this->assertEquals(Order::TYPE_SALE, $order->type);
        $this->assertEquals(Order::STATUS_SHIPPED, $order->status, '由送货单生成的订单应为已发货');
        $this->assertEquals($customer->id, $order->customer_id, '应复制送货单客户');
        $this->assertEquals('镀液C', $order->items->first()->product_name, '应复制明细');
        // 送货单表单不采集单价/金额，故生成的订单明细单价与合计默认 0（需到订单页补填单价）
        $this->assertEquals('0.00', $order->total_amount, '送货单无单价，订单总额默认 0');
        $this->assertEquals(0.0, (float) $order->items->first()->unit_price, '送货单无单价，订单明细单价默认 0');
        $this->assertEquals('2026-08-10', $order->delivery_date?->format('Y-m-d'), '出货日期应取送货单出具日');

        // 送货单应自动关联到新生成的订单
        $delivery->refresh();
        $this->assertEquals($order->id, $delivery->order_id, '送货单 order_id 应指向新生成的订单');
    }

    public function test_送货单重复生成订单幂等_只跳已有(): void
    {
        $customer = Customer::create(['name' => '送货幂等客户', 'contact_name' => '郑', 'phone' => '133']);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'D-2026-7801', 'title' => '送货单', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-11',
            'data' => ['items' => [['name' => 'P2', 'spec' => '1', 'qty' => '2', 'unit' => '件']]],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])->call('generateOrderFromDelivery');
        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])->call('generateOrderFromDelivery');

        $this->assertEquals(1, Order::where('source_document_id', $delivery->id)->count(), '重复生成不应新建第二张订单');
    }

    public function test_文件列表入口_由送货单生成已发货订单并自动关联(): void
    {
        $customer = Customer::create(['name' => '列表入口客户', 'contact_name' => '冯', 'phone' => '132']);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'D-2026-7901', 'title' => '送货单', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-12',
            'data' => ['items' => [['name' => '镀液D', 'spec' => '10L', 'qty' => '2', 'unit' => '桶']]],
        ]);

        Livewire::test(Files::class)->call('createOrderFromDoc', $delivery->id);

        $order = Order::where('source_document_id', $delivery->id)->first();
        $this->assertNotNull($order, '应生成销售订单');
        $this->assertEquals(Order::STATUS_SHIPPED, $order->status, '文件列表入口生成的订单应为已发货');
        $this->assertEquals('0.00', $order->total_amount);
        $this->assertEquals('2026-08-12', $order->delivery_date?->format('Y-m-d'));

        $delivery->refresh();
        $this->assertEquals($order->id, $delivery->order_id, '送货单应自动关联到新订单');
    }

    public function test_送货单带单价_未填金额时按单价乘数量推算(): void
    {
        $customer = Customer::create(['name' => '带价客户', 'contact_name' => '何', 'phone' => '131']);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'D-2026-7101', 'title' => '送货单', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-13',
            'data' => ['items' => [['name' => '镀液E', 'spec' => '20L', 'qty' => '3', 'unit' => '桶', 'price' => '80']]],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->call('generateOrderFromDelivery');

        $order = Order::where('source_document_id', $delivery->id)->first();
        $this->assertNotNull($order);
        $this->assertEquals('80.00', $order->items->first()->unit_price, '应复制单价');
        $this->assertEquals('240.00', $order->total_amount, '未填金额时应按 单价×数量 = 80×3 推算');
    }

    public function test_送货单同时填单价与金额_优先用手填金额(): void
    {
        $customer = Customer::create(['name' => '单价金额客户', 'contact_name' => '吕', 'phone' => '130']);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'D-2026-7201', 'title' => '送货单', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-14',
            'data' => ['items' => [['name' => '镀液F', 'spec' => '20L', 'qty' => '2', 'unit' => '桶', 'price' => '80', 'amount' => '150']]],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->call('generateOrderFromDelivery');

        $order = Order::where('source_document_id', $delivery->id)->first();
        $this->assertNotNull($order);
        $this->assertEquals('80.00', $order->items->first()->unit_price);
        $this->assertEquals('150.00', $order->total_amount, '同时填单价与金额时应优先用手填金额');
    }
}
