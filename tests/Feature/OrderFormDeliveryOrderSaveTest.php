<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\OrderForm;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 回归测试：由送货单一键生成的销售订单，在订单表单里保存不应报错。
 *
 * 历史 Bug：OrderForm::updatedItems() 的第 2 个参数曾强制为 string，
 * 而 Livewire 在「整包同步 items 数组」（增删明细行后前端回传整个数组）时
 * 会以 null 调用该钩子，抛出
 * TypeError: Argument #2 ($key) must be of type string, null given，
 * 导致订单编辑/保存直接崩溃。
 */
class OrderFormDeliveryOrderSaveTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 建一张带明细的送货单，并一键生成销售订单，返回生成的订单。
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function makeOrderFromDelivery(string $tag, array $items): Order
    {
        $customer = Customer::create([
            'name' => $tag . '-' . uniqid(),
            'address' => '惠州市仲恺高新区',
            'contact_name' => '吴先生',
            'phone' => '13400000000',
        ]);

        $delivery = Document::create([
            'type' => 'delivery',
            'doc_no' => 'D-' . uniqid(),
            'title' => '送货单 ' . $tag,
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-10',
            'data' => [
                'customer_name' => $customer->name,
                'customer_address' => '惠州市仲恺高新区',
                'items' => $items,
            ],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->call('generateOrderFromDelivery');

        $order = Order::where('source_document_id', $delivery->id)->first();
        $this->assertNotNull($order, '送货单应成功生成销售订单');

        return $order;
    }

    public function test_送货单生成订单后在订单表单保存不报错(): void
    {
        $order = $this->makeOrderFromDelivery('送货生成', [
            ['name' => '镀液C', 'spec' => '20L', 'qty' => '4', 'unit' => '桶'],
        ]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('save');

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
    }

    /**
     * 核心回归点：整包同步 items（增删明细行后 Livewire 以 null key 触发 updatedItems）后保存。
     * 修复前此处会抛 TypeError。
     */
    public function test_整包同步items后保存不报错(): void
    {
        $order = $this->makeOrderFromDelivery('整包同步', [
            ['name' => '镀液A', 'spec' => '25L', 'qty' => '2', 'unit' => '件'],
        ]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('items', [
                [
                    'product_id' => '',
                    'product_name' => '镀液A',
                    'spec' => '25L',
                    'qty' => '2',
                    'unit' => '件',
                    'unit_price' => '100',
                    'subtotal' => '200.00',
                    'remark' => '',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_name' => '镀液A',
            'subtotal' => '200.00',
        ]);
    }

    /**
     * 直接把 items 整包置空（等价于删掉最后一行明细），同样不应抛 TypeError。
     */
    public function test_整包同步为空数组后保存不报错(): void
    {
        $order = $this->makeOrderFromDelivery('整包清空', [
            ['name' => '镀液B', 'spec' => '20L', 'qty' => '1', 'unit' => '桶'],
        ]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('items', [])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $order->id]);
    }

    public function test_改明细单价后保存不报错并重算小计(): void
    {
        $order = $this->makeOrderFromDelivery('改单价', [
            ['name' => '镀液D', 'spec' => '20L', 'qty' => '2', 'unit' => '件'],
        ]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('items.0.unit_price', '120')
            ->assertSet('items.0.subtotal', '240.00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'total_amount' => '240.00',
        ]);
    }

    public function test_空明细订单保存不报错(): void
    {
        $order = $this->makeOrderFromDelivery('空明细', []);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
    }
}
