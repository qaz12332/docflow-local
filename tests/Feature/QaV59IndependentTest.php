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
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立验收（严过关）——v5.9.0 订单 / 送货单流程打磨。
 *
 * 独立编写，不复用工程师的 OrderFlowV59Test；覆盖 H1–H4 四条线：
 *  H1 防重复建单、H2 客户单号/客户订单日期、H3 保存跳转+下一步提示+列表送货、H4 回归/版本。
 */
class QaV59IndependentTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(string $name, string $address = '惠州地址', ?string $shipping = null): Customer
    {
        $payload = [
            'name' => $name,
            'address' => $address,
            'contact_name' => '吴先生',
            'phone' => '13800000000',
        ];
        if ($shipping !== null) {
            $payload['shipping_address'] = $shipping;
        }

        return Customer::create($payload);
    }

    /** @param array<string, mixed> $overrides */
    private function makeOrder(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_no' => 'XS-' . uniqid(),
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT,
            'order_date' => now()->format('Y-m-d'),
            'total_amount' => '0.00',
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function makeDelivery(array $overrides = []): Document
    {
        return Document::create(array_merge([
            'type' => 'delivery',
            'doc_no' => 'D-' . uniqid(),
            'title' => '送货单',
            'issued_date' => now()->format('Y-m-d'),
            'data' => ['items' => [['name' => '镀液', 'spec' => '20L', 'qty' => '2', 'unit' => '桶']]],
        ], $overrides));
    }

    private function csvFrom($response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    // =====================================================================
    // H1 防重复建单
    // =====================================================================

    /** H1-A：订单 → OrderForm::generateDelivery() 生成送货单 → 送货单页不显示补单按钮，只显示已关联订单入口。 */
    public function test_h1_场景A_已关联订单的送货单页不显示补单按钮(): void
    {
        $customer = $this->makeCustomer('场景A客户', '地址A', '发货地址A');
        $order = $this->makeOrder(['customer_id' => $customer->id]);
        $order->items()->create(['product_name' => '镀液A', 'spec' => '20L', 'qty' => 3, 'unit' => '桶', 'unit_price' => 10, 'subtotal' => 30]);

        // 由订单详情页生成送货单
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('generateDelivery')
            ->assertRedirect();

        $delivery = Document::where('order_id', $order->id)->where('type', 'delivery')->firstOrFail();
        $this->assertSame($order->id, (int) $delivery->order_id);

        // 打开送货单编辑页：不再提供「生成销售订单」入口
        $page = Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id]);
        $page->assertDontSee('generateOrderFromDelivery')
            ->assertDontSee('生成销售订单（已发货）')
            ->assertSee('已关联订单')
            ->assertSee($order->order_no)
            ->assertSeeHtml(route('orders.edit', $order->id));
    }

    /** H1-A2：对已关联订单的送货单直接调用 generateOrderFromDelivery → 不新建订单，跳原订单。 */
    public function test_h1_场景A_直接调用生成订单被服务端兜底(): void
    {
        $customer = $this->makeCustomer('场景A2客户');
        $order = $this->makeOrder(['customer_id' => $customer->id, 'status' => Order::STATUS_SHIPPED]);
        $delivery = $this->makeDelivery(['customer_id' => $customer->id, 'order_id' => $order->id]);

        $ordersBefore = Order::count();
        $docsBefore = Document::count();

        $page = Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->call('generateOrderFromDelivery');

        $page->assertRedirect(route('orders.edit', $order->id));
        $this->assertSame($ordersBefore, Order::count(), '已关联订单的送货单不得再新建订单');
        $this->assertSame($docsBefore, Document::count());
        $this->assertSame($order->id, (int) $delivery->fresh()->order_id, 'delivery.order_id 不应被改写');
    }

    /** H1-B：未关联订单的送货单仍显示补单按钮，且 generateOrderFromDelivery 能生成一张已发货订单并回链。 */
    public function test_h1_场景B_未关联送货单仍可补单(): void
    {
        $customer = $this->makeCustomer('场景B客户');
        $delivery = $this->makeDelivery(['customer_id' => $customer->id]);

        $page = Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id]);
        $page->assertSee('generateOrderFromDelivery')
            ->assertSee('生成销售订单（已发货）')
            ->assertSee('还没关联订单');

        $page->call('generateOrderFromDelivery');

        $order = Order::where('source_document_id', $delivery->id)->firstOrFail();
        $page->assertRedirect(route('orders.edit', $order->id));
        $this->assertSame(Order::STATUS_SHIPPED, $order->status, '补单生成的订单应为已发货');
        $this->assertSame($order->id, (int) $delivery->fresh()->order_id, '送货单应回链新订单');
    }

    /** H1-C：Files::createOrderFromDoc 对已关联订单的送货单不新建订单，redirect 已有订单；列表显示「已生成订单 ↗」。 */
    public function test_h1_Files对已关联订单的送货单不重复建单(): void
    {
        $customer = $this->makeCustomer('Files已关联客户');
        $order = $this->makeOrder(['customer_id' => $customer->id, 'status' => Order::STATUS_SHIPPED]);
        $delivery = $this->makeDelivery(['customer_id' => $customer->id, 'order_id' => $order->id]);

        $ordersBefore = Order::count();

        Livewire::test(Files::class)
            ->call('createOrderFromDoc', $delivery->id)
            ->assertRedirect(route('orders.edit', $order->id));

        $this->assertSame($ordersBefore, Order::count(), 'Files 入口也不得为已关联订单的送货单新建订单');
        $this->assertSame($order->id, (int) $delivery->fresh()->order_id);

        // 文件列表里该行显示「已生成订单 ↗」而非「生成订单」按钮
        Livewire::test(Files::class)
            ->assertSee('已生成订单 ↗')
            ->assertSeeHtml(route('orders.edit', $order->id));
    }

    /** H1-C2：Files::createOrderFromDoc 对未关联的送货单仍能生成订单（既有能力不能破）。 */
    public function test_h1_Files对未关联送货单仍能生成订单(): void
    {
        $customer = $this->makeCustomer('Files未关联客户');
        $delivery = $this->makeDelivery(['customer_id' => $customer->id]);

        $ordersBefore = Order::count();

        $comp = Livewire::test(Files::class)->call('createOrderFromDoc', $delivery->id);

        $order = Order::where('source_document_id', $delivery->id)->firstOrFail();
        $comp->assertRedirect(route('orders.edit', $order->id));
        $this->assertSame($ordersBefore + 1, Order::count());
        $this->assertSame(Order::STATUS_SHIPPED, $order->status);
        $this->assertSame($order->id, (int) $delivery->fresh()->order_id);
    }

    /**
     * H1-D：订单被删除后的送货单（FK onDelete('set null') → order_id 变 null）不崩溃，
     * 应回到「未关联」状态（补单按钮重新出现），且可再次补单。
     *
     * 说明：documents.order_id 有外键 onDelete('set null')，DB 层不可能出现「悬空 id」，
     * 因此「悬空」在真实场景中表现为 order_id=null，本用例覆盖该现实路径。
     */
    public function test_h1_订单被删后送货单回到未关联状态且可再补单(): void
    {
        $customer = $this->makeCustomer('悬空客户');
        $order = $this->makeOrder(['customer_id' => $customer->id]);
        $delivery = $this->makeDelivery(['customer_id' => $customer->id, 'order_id' => $order->id]);

        // 删除订单 → FK onDelete('set null') 应把送货单的 order_id 置空
        $order->delete();
        $this->assertNull($delivery->fresh()->order_id, '订单删除后送货单 order_id 应被外键置空');

        $page = Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id]);
        $page->assertSee('generateOrderFromDelivery'); // 回到未关联 → 补单按钮重新出现

        $page->call('generateOrderFromDelivery');

        $this->assertSame(1, Order::count(), '应能重新补建一张订单');
        $newOrder = Order::firstOrFail();
        $this->assertSame($newOrder->id, (int) $delivery->fresh()->order_id, '补单后应重新回链');
    }

    /** H1-E：Order::createDeliveryDocument() 共用口径（单号/明细/备注/地址优先 shipping_address/issued_date/order_id）。 */
    public function test_h1_createDeliveryDocument字段口径(): void
    {
        $customer = $this->makeCustomer('口径客户', '默认地址A', '发货地址B');
        $order = $this->makeOrder(['customer_id' => $customer->id]);
        $order->items()->create([
            'product_name' => '镀液X', 'spec' => '20L', 'qty' => 3, 'unit' => '桶',
            'unit_price' => 10, 'subtotal' => 30, 'remark' => '加急',
        ]);

        $doc = $order->createDeliveryDocument();

        $this->assertSame('delivery', $doc->type);
        $this->assertMatchesRegularExpression('/^S-\d{4}-\d{4}$/', $doc->doc_no, '送货单号应为 S-年-序号');
        $this->assertSame('送货单 ' . $doc->doc_no, $doc->title);
        $this->assertSame($order->id, (int) $doc->order_id);
        $this->assertSame($customer->id, (int) $doc->customer_id);
        $this->assertSame(now()->format('Y-m-d'), $doc->issued_date?->format('Y-m-d'), 'issued_date 应为今天');

        $data = $doc->data;
        $this->assertSame('口径客户', $data['customer_name']);
        $this->assertSame('发货地址B', $data['customer_address'], '客户地址应优先取 shipping_address');
        $this->assertCount(1, $data['items']);
        $item = $data['items'][0];
        $this->assertSame('镀液X', $item['name']);
        $this->assertSame('20L', $item['spec']);
        $this->assertEquals(3, (float) $item['qty']);
        $this->assertSame('桶', $item['unit']);
        $this->assertSame('加急', $item['remark']);

        // 四条免责默认备注
        $this->assertSame(4, substr_count((string) $data['remark'], "\n") + 1);
        $this->assertStringContainsString('24 小时内验收', $data['remark']);
    }

    /** H1-E2：OrderForm::generateDelivery 与 createDeliveryDocument 生成的两张单，data 结构/备注/明细完全一致。 */
    public function test_h1_两处生成送货单口径一致(): void
    {
        $customer = $this->makeCustomer('一致客户', '地址A', '发货地址B');
        $order1 = $this->makeOrder(['customer_id' => $customer->id]);
        $order1->items()->create(['product_name' => '镀液Y', 'spec' => '10L', 'qty' => 2, 'unit' => '桶', 'unit_price' => 5, 'subtotal' => 10]);
        $order2 = $this->makeOrder(['customer_id' => $customer->id]);
        $order2->items()->create(['product_name' => '镀液Y', 'spec' => '10L', 'qty' => 2, 'unit' => '桶', 'unit_price' => 5, 'subtotal' => 10]);

        Livewire::test(OrderForm::class, ['id' => $order1->id])->call('generateDelivery');
        $docForm = Document::where('order_id', $order1->id)->where('type', 'delivery')->firstOrFail();
        $docModel = $order2->createDeliveryDocument();

        $this->assertSame(array_keys($docForm->data), array_keys($docModel->data), 'data 字段集合应一致');
        $this->assertSame($docForm->data['remark'], $docModel->data['remark'], '默认备注应一致');
        $this->assertSame($docForm->data['items'], $docModel->data['items'], '明细复制口径应一致');
        $this->assertSame($docForm->data['customer_address'], $docModel->data['customer_address']);
    }

    /** H1-F：OrderForm::generateDelivery 幂等（重复调用只跳已有，不建第二张）；未保存订单时给错误提示不崩。 */
    public function test_h1_OrderForm_generateDelivery幂等且未保存有提示(): void
    {
        $customer = $this->makeCustomer('幂等客户');
        $order = $this->makeOrder(['customer_id' => $customer->id]);

        Livewire::test(OrderForm::class, ['id' => $order->id])->call('generateDelivery');
        $doc = Document::where('order_id', $order->id)->where('type', 'delivery')->firstOrFail();

        // 第二次：仍跳同一张，不新建
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('generateDelivery')
            ->assertRedirect(route('documents.edit', $doc->id));
        $this->assertSame(1, Document::where('order_id', $order->id)->where('type', 'delivery')->count());

        // 新建订单尚未保存 → 只报错不 500
        Livewire::test(OrderForm::class)
            ->call('generateDelivery')
            ->assertHasErrors('orderId');
    }

    // =====================================================================
    // H2 客户单号 / 客户订单日期
    // =====================================================================

    /** H2-A：迁移列存在，且迁移 up() 幂等（重复执行不报错）。 */
    public function test_h2_迁移列存在且幂等(): void
    {
        $this->assertTrue(Schema::hasColumn('orders', 'customer_order_no'));
        $this->assertTrue(Schema::hasColumn('orders', 'customer_order_date'));

        $migration = require database_path('migrations/2026_12_20_000002_add_customer_order_fields_to_orders.php');
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('orders', 'customer_order_no'));
        $this->assertTrue(Schema::hasColumn('orders', 'customer_order_date'));
    }

    /** H2-B：OrderForm 新建保存两字段并可回读；编辑修改后落库。 */
    public function test_h2_订单表单保存并回读客户单号与日期(): void
    {
        $customer = $this->makeCustomer('H2客户');

        Livewire::test(OrderForm::class)
            ->set('type', 'sale')
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-H2-0001')
            ->set('customer_order_no', 'PO-2026-001')
            ->set('customer_order_date', '2026-12-01')
            ->call('save')
            ->assertHasNoErrors();

        $order = Order::where('order_no', 'XS-H2-0001')->firstOrFail();
        $this->assertSame('PO-2026-001', $order->customer_order_no);
        $this->assertSame('2026-12-01', $order->customer_order_date?->format('Y-m-d'));

        // 回读
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->assertSet('customer_order_no', 'PO-2026-001')
            ->assertSet('customer_order_date', '2026-12-01');

        // 编辑修改
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('customer_order_no', 'PO-2026-002')
            ->set('customer_order_date', '2026-12-05')
            ->call('save')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame('PO-2026-002', $order->customer_order_no);
        $this->assertSame('2026-12-05', $order->customer_order_date?->format('Y-m-d'));
    }

    /** H2-C：两字段留空可正常保存（不报错、不落脏数据）。 */
    public function test_h2_两字段留空可正常保存(): void
    {
        $customer = $this->makeCustomer('H2空值客户');

        Livewire::test(OrderForm::class)
            ->set('type', 'sale')
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-H2-0002')
            ->set('customer_order_no', '')
            ->set('customer_order_date', '')
            ->call('save')
            ->assertHasNoErrors();

        $order = Order::where('order_no', 'XS-H2-0002')->firstOrFail();
        $this->assertNull($order->customer_order_date);
        $this->assertTrue($order->customer_order_no === null || $order->customer_order_no === '');
    }

    /** H2-D：非法日期 / 超长客户单号报错，且不落库。 */
    public function test_h2_非法日期与超长客户单号校验报错不落库(): void
    {
        $customer = $this->makeCustomer('H2校验客户');
        $before = Order::count();

        Livewire::test(OrderForm::class)
            ->set('type', 'sale')
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-H2-0003')
            ->set('customer_order_date', 'not-a-date')
            ->call('save')
            ->assertHasErrors('customer_order_date');

        $this->assertSame($before, Order::count(), '非法日期不得落库');

        Livewire::test(OrderForm::class)
            ->set('type', 'sale')
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-H2-0004')
            ->set('customer_order_no', str_repeat('A', 61))
            ->call('save')
            ->assertHasErrors('customer_order_no');

        $this->assertSame($before, Order::count(), '超长客户单号不得落库');
    }

    /** H2-E：订单列表显示客户单号（空值显示 —），并可按客户单号搜索只命中目标。 */
    public function test_h2_订单列表显示客户单号并可按其搜索(): void
    {
        $customer = $this->makeCustomer('H2列表客户');
        $target = $this->makeOrder(['order_no' => 'XS-H2-1001', 'customer_order_no' => 'PO-ABC-777', 'customer_id' => $customer->id]);
        $other = $this->makeOrder(['order_no' => 'XS-H2-1002', 'customer_order_no' => 'PO-XYZ-999', 'customer_id' => $customer->id]);
        $blank = $this->makeOrder(['order_no' => 'XS-H2-1003', 'customer_order_no' => null, 'customer_id' => $customer->id]);

        $c = Livewire::test(Orders::class);
        $c->assertSee('客户单号')
            ->assertSee('PO-ABC-777')
            ->assertSee('PO-XYZ-999')
            ->assertSeeHtml('title="">—</td>'); // 空客户单号单元格精确显示破折号

        $c->set('search', 'PO-ABC-777');
        $rows = collect($c->viewData('orders')->items())->pluck('id')->all();
        $this->assertSame([$target->id], $rows, '按客户单号搜索应只命中目标订单');
        $c->assertSee('XS-H2-1001')->assertDontSee('XS-H2-1002')->assertDontSee('XS-H2-1003');
    }

    /** H2-E2：新增客户单号列后，订单列表分页仍按 15 条/页工作（不破坏既有分页）。 */
    public function test_h2_订单列表分页仍按15条每页(): void
    {
        $customer = $this->makeCustomer('H2分页客户');
        for ($i = 1; $i <= 16; $i++) {
            $this->makeOrder([
                'order_no' => 'XS-H2-P' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'customer_id' => $customer->id,
                'customer_order_no' => 'PO-PAGE-' . $i,
            ]);
        }

        $c = Livewire::test(Orders::class);
        $page1 = $c->viewData('orders');
        $this->assertSame(16, $page1->total());
        $this->assertCount(15, $page1->items(), '第 1 页应恰好 15 条');
    }

    /** H2-G2：orders/index 的 with('documents') 应只发 1 条 documents 查询（无 N+1）。 */
    public function test_h2_订单列表documents预加载无N1(): void
    {
        $customer = $this->makeCustomer('H2N1客户');
        for ($i = 1; $i <= 6; $i++) {
            $o = $this->makeOrder(['order_no' => 'XS-H2-N1-' . $i, 'customer_id' => $customer->id]);
            $this->makeDelivery(['customer_id' => $customer->id, 'order_id' => $o->id]);
        }

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        Livewire::test(Orders::class);
        $log = \Illuminate\Support\Facades\DB::getQueryLog();
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $docQueries = array_filter($log, fn ($q) => str_contains($q['query'], 'from "documents"'));
        $this->assertCount(1, $docQueries, 'documents 应预加载为 1 条查询，而不是每个订单 1 条（N+1）');
    }

    /** H2-F：客户名 / 订单号搜索仍正常（新增客户单号搜索不影响原口径）。 */
    public function test_h2_客户名与订单号搜索仍正常(): void
    {
        $c1 = $this->makeCustomer('甲客户唯一名');
        $c2 = $this->makeCustomer('乙客户唯一名');
        $o1 = $this->makeOrder(['order_no' => 'XS-H2-2001', 'customer_id' => $c1->id, 'customer_order_no' => 'PO-ONE']);
        $o2 = $this->makeOrder(['order_no' => 'XS-H2-2002', 'customer_id' => $c2->id, 'customer_order_no' => 'PO-TWO']);

        $c = Livewire::test(Orders::class)->set('search', '甲客户唯一名');
        $this->assertSame([$o1->id], collect($c->viewData('orders')->items())->pluck('id')->all());

        $c->set('search', 'XS-H2-2002');
        $this->assertSame([$o2->id], collect($c->viewData('orders')->items())->pluck('id')->all());
    }

    /** H2-G：exportCsv 的搜索也认客户单号（导出内容随之过滤）。 */
    public function test_h2_导出CSV搜索也认客户单号(): void
    {
        $customer = $this->makeCustomer('H2导出客户');
        $this->makeOrder(['order_no' => 'XS-H2-3001', 'customer_order_no' => 'PO-CSV-123', 'customer_id' => $customer->id]);
        $this->makeOrder(['order_no' => 'XS-H2-3002', 'customer_order_no' => 'PO-OTHER-456', 'customer_id' => $customer->id]);

        $c = Livewire::test(Orders::class)->set('search', 'PO-CSV-123');
        $csv = $this->csvFrom($c->instance()->exportCsv());

        $this->assertStringContainsString('XS-H2-3001', $csv);
        $this->assertStringNotContainsString('XS-H2-3002', $csv);
    }

    // =====================================================================
    // H3 保存跳转 / 下一步提示 / 列表送货
    // =====================================================================

    /** H3-A：新建订单保存后 redirect orders.edit（不是列表），且详情页可见 flash notify。 */
    public function test_h3_新建订单保存后停在详情页(): void
    {
        $customer = $this->makeCustomer('H3新建客户');

        $c = Livewire::test(OrderForm::class)
            ->set('type', 'sale')
            ->set('customer_id', $customer->id)
            ->set('order_no', 'XS-H3-0001')
            ->set('order_date', '2026-12-20')
            ->call('save')
            ->assertHasNoErrors();

        $order = Order::where('order_no', 'XS-H3-0001')->firstOrFail();
        $c->assertRedirect(route('orders.edit', $order->id));

        // 详情页在 flash 存在时渲染提示条（直接以 notify 会话数据验证详情页展示）
        $this->withSession(['notify' => '已保存订单 XS-H3-0001']);
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->assertSee('已保存订单 XS-H3-0001');
    }

    /** H3-B：编辑已有订单保存 → 仍 redirect 同 id 的 orders.edit。 */
    public function test_h3_编辑订单保存后仍停在详情页(): void
    {
        $customer = $this->makeCustomer('H3编辑客户');
        $order = $this->makeOrder(['order_no' => 'XS-H3-0002', 'customer_id' => $customer->id, 'remark' => '原备注']);

        $c = Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('remark', '改后备注')
            ->call('save')
            ->assertHasNoErrors();

        $c->assertRedirect(route('orders.edit', $order->id));
        $this->assertSame('改后备注', $order->fresh()->remark);
    }

    /** H3-C：已结款订单保存仍被拦截（既有行为不变）：不落库、仍跳详情页。 */
    public function test_h3_已结款订单保存仍被拦截(): void
    {
        $customer = $this->makeCustomer('H3结款客户');
        $order = $this->makeOrder([
            'order_no' => 'XS-H3-0003',
            'customer_id' => $customer->id,
            'status' => Order::STATUS_SETTLED,
            'remark' => '原备注',
        ]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('remark', '想偷改')
            ->call('save')
            ->assertRedirect(route('orders.edit', $order->id));

        $this->assertSame('原备注', $order->fresh()->remark, '已结款订单不应被修改');
    }

    /** H3-D1：详情页提示——草稿且无送货单：下一步 + 生成送货单按钮。 */
    public function test_h3_草稿无送货单提示下一步并显示生成按钮(): void
    {
        $customer = $this->makeCustomer('H3提示1');
        $order = $this->makeOrder(['customer_id' => $customer->id]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->assertSee('下一步')
            ->assertSee('生成送货单')
            ->assertSeeHtml('wire:click="generateDelivery"');
    }

    /** H3-D2：详情页提示——草稿已有送货单：不再显示生成按钮，改显示送货单入口与保存提示。 */
    public function test_h3_草稿已有送货单改显示送货单入口(): void
    {
        $customer = $this->makeCustomer('H3提示2');
        $order = $this->makeOrder(['customer_id' => $customer->id]);
        $doc = $this->makeDelivery(['customer_id' => $customer->id, 'order_id' => $order->id]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->assertDontSeeHtml('wire:click="generateDelivery"')
            ->assertSee('已生成')
            ->assertSee($doc->doc_no)
            ->assertSeeHtml(route('documents.edit', $doc->id))
            ->assertSee('保存该送货单');
    }

    /** H3-D3：shipped / reconciled / settled 三种状态各自给出正确的下一步文案。 */
    public function test_h3_已发货已对账已结款提示文案(): void
    {
        $customer = $this->makeCustomer('H3提示3');

        $shipped = $this->makeOrder(['customer_id' => $customer->id, 'status' => Order::STATUS_SHIPPED]);
        Livewire::test(OrderForm::class, ['id' => $shipped->id])->assertSee('对账');

        $reconciled = $this->makeOrder(['customer_id' => $customer->id, 'status' => Order::STATUS_RECONCILED]);
        Livewire::test(OrderForm::class, ['id' => $reconciled->id])->assertSee('标记已结款');

        $settled = $this->makeOrder(['customer_id' => $customer->id, 'status' => Order::STATUS_SETTLED]);
        Livewire::test(OrderForm::class, ['id' => $settled->id])->assertSee('已完成');
    }

    /** H3-D4：采购订单不显示销售「下一步」提示。 */
    public function test_h3_采购订单不显示下一步提示(): void
    {
        $customer = $this->makeCustomer('H3采购客户');
        $order = $this->makeOrder(['customer_id' => $customer->id, 'type' => Order::TYPE_PURCHASE]);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->assertDontSee('下一步')
            ->assertDontSeeHtml('wire:click="generateDelivery"');
    }

    /** H3-E：列表「🚚 送货」按钮仅对「销售 + 草稿 + 无送货单」显示。 */
    public function test_h3_列表送货按钮仅对销售草稿无送货单显示(): void
    {
        $customer = $this->makeCustomer('H3列表客户');

        // 应显示
        $saleDraftNoDoc = $this->makeOrder(['order_no' => 'XS-H3-9001', 'customer_id' => $customer->id]);
        $c = Livewire::test(Orders::class);
        $c->assertSee('🚚 送货');
        $c->assertSeeHtml('wire:click="generateDelivery(' . $saleDraftNoDoc->id . ')"');

        // 不应显示的情况：逐一造单后刷新断言
        $this->makeDelivery(['customer_id' => $customer->id, 'order_id' => $saleDraftNoDoc->id]); // 该草稿已有送货单
        Livewire::test(Orders::class)->assertDontSee('🚚 送货');

        // 采购草稿
        $this->makeOrder(['order_no' => 'CG-H3-9002', 'customer_id' => $customer->id, 'type' => Order::TYPE_PURCHASE]);
        // 销售已发货
        $this->makeOrder(['order_no' => 'XS-H3-9003', 'customer_id' => $customer->id, 'status' => Order::STATUS_SHIPPED]);
        // 销售已对账
        $this->makeOrder(['order_no' => 'XS-H3-9004', 'customer_id' => $customer->id, 'status' => Order::STATUS_RECONCILED]);
        // 销售已结款
        $this->makeOrder(['order_no' => 'XS-H3-9005', 'customer_id' => $customer->id, 'status' => Order::STATUS_SETTLED]);

        Livewire::test(Orders::class)->assertDontSee('🚚 送货');
    }

    /** H3-F：Orders::generateDelivery 成功创建 1 张送货单（字段/跳 documents.edit）；重复调用幂等。 */
    public function test_h3_列表一键送货生成送货单并幂等(): void
    {
        $customer = $this->makeCustomer('H3送货客户', '地址A', '发货地址B');
        $order = $this->makeOrder(['order_no' => 'XS-H3-9101', 'customer_id' => $customer->id]);
        $order->items()->create(['product_name' => '镀液Z', 'spec' => '5L', 'qty' => 2, 'unit' => '桶', 'unit_price' => 8, 'subtotal' => 16]);

        $c = Livewire::test(Orders::class)->call('generateDelivery', $order->id);
        $doc = Document::where('order_id', $order->id)->where('type', 'delivery')->firstOrFail();
        $c->assertRedirect(route('documents.edit', $doc->id));

        $this->assertMatchesRegularExpression('/^S-\d{4}-\d{4}$/', $doc->doc_no);
        $this->assertSame('delivery', $doc->type);
        $this->assertSame($customer->id, (int) $doc->customer_id);
        $this->assertSame('镀液Z', $doc->data['items'][0]['name'] ?? null);
        $this->assertSame('发货地址B', $doc->data['customer_address'] ?? null);

        // 重复调用：跳已有、不新建
        Livewire::test(Orders::class)
            ->call('generateDelivery', $order->id)
            ->assertRedirect(route('documents.edit', $doc->id));
        $this->assertSame(1, Document::where('order_id', $order->id)->where('type', 'delivery')->count());
    }

    /** H3-G：Orders::generateDelivery 对采购订单 / 非草稿销售单拒绝，不创建送货单。 */
    public function test_h3_列表一键送货对采购与非草稿拒绝(): void
    {
        $customer = $this->makeCustomer('H3拒绝客户');

        $purchase = $this->makeOrder(['order_no' => 'CG-H3-9201', 'customer_id' => $customer->id, 'type' => Order::TYPE_PURCHASE]);
        $shipped = $this->makeOrder(['order_no' => 'XS-H3-9202', 'customer_id' => $customer->id, 'status' => Order::STATUS_SHIPPED]);

        Livewire::test(Orders::class)
            ->call('generateDelivery', $purchase->id)
            ->assertSee('仅销售草稿订单可生成送货单');
        $this->assertSame(0, Document::where('order_id', $purchase->id)->count(), '采购订单不得生成送货单');

        Livewire::test(Orders::class)->call('generateDelivery', $shipped->id);
        $this->assertSame(0, Document::where('order_id', $shipped->id)->count(), '非草稿销售单不得生成送货单');
    }

    // =====================================================================
    // H4 版本
    // =====================================================================

    /** H4-A：版本 5.11.0 / 2026-12-21 与 CHANGELOG 首条一致。 */
    public function test_h4_版本与变更记录(): void
    {
        $this->assertSame('5.11.0', (string) config('version.app'));
        $this->assertSame('2026-12-21', (string) config('version.released_at'));

        $changelog = (string) file_get_contents(base_path('VERSION-CHANGELOG.md'));
        $this->assertStringContainsString('- v5.9.0 (2026-12-20)', $changelog);
        // v5.9.0 行应排在 v5.8.0 行之前（首条）
        $this->assertLessThan(strpos($changelog, '- v5.8.0 (2026-12-20)'), strpos($changelog, '- v5.9.0 (2026-12-20)'));
    }
}
