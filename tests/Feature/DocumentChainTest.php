<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 端到端业务链（文档侧）：报价单 → 合同（关联报价单）→ 一键生成销售订单。
 * 这是此前测试未覆盖的盲区；订单之后的「送货→对账→结款→入账」已由 SettlementAndDeliveryTest 覆盖。
 */
class DocumentChainTest extends TestCase
{
    use RefreshDatabase;

    public function test_报价单创建并自动带出客户与合计(): void
    {
        $customer = Customer::create([
            'name' => '全链路科技', 'address' => '东莞市沙田镇', 'contact_name' => '王经理', 'phone' => '13800000000',
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('selectedCustomerId', $customer->id)
            ->set('data.items.0', [
                'name' => 'Ni-P66 镀液', 'spec' => '20L/桶', 'qty' => '2', 'unit' => '桶', 'price' => '400', 'amount' => '',
            ])
            ->call('save');

        $quote = Document::where('type', 'quotation')->latest('id')->first();
        $this->assertNotNull($quote, '报价单应创建成功');
        $this->assertEquals($customer->id, $quote->customer_id);
        $this->assertEquals('全链路科技', $quote->data['customer_name'], '选择客户后应自动带出客户名称');
        $this->assertEquals('Ni-P66 镀液', $quote->data['items'][0]['name']);
        $this->assertEquals('800.00', $quote->data['total'] ?? null, '明细合计应自动计算 2×400=800');
        $this->assertStringStartsWith('Q-', $quote->doc_no);
    }

    public function test_合同关联报价单带出甲方与明细_且order_id留空(): void
    {
        $customer = Customer::create(['name' => '甲方公司', 'address' => '深圳', 'contact_name' => '李', 'phone' => '139']);
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-7777', 'title' => '报价 Q-2026-7777',
            'customer_id' => $customer->id, 'issued_date' => '2026-08-01',
            'data' => [
                'customer_name' => '甲方公司', 'customer_address' => '深圳', 'contact' => '李', 'phone' => '139',
                'items' => [['name' => 'S-除锈活化剂', 'spec' => '25kg/桶', 'qty' => '10', 'unit' => '桶', 'price' => '30', 'amount' => '300']],
            ],
        ]);

        $form = Livewire::test(DocumentForm::class, ['type' => 'contract'])
            ->set('selectedQuotationId', $quote->id);

        // 关联报价单后应自动带出甲方客户与明细
        $form->assertSet('selectedCustomerId', $customer->id);
        $form->assertSet('data.items.0.name', 'S-除锈活化剂');
        $form->call('save');

        $contract = Document::where('type', 'contract')->latest('id')->first();
        $this->assertNotNull($contract);
        $this->assertEquals($quote->id, $contract->quotation_id, '合同应写入独立的 quotation_id');
        $this->assertNull($contract->order_id, '合同 order_id 必须留空（不能存报价单 id，否则外键崩溃）');
        $this->assertEquals($customer->id, $contract->customer_id);
    }

    public function test_由合同一键生成销售订单并复制客户与明细(): void
    {
        $customer = Customer::create(['name' => '下单客户', 'address' => '广州', 'contact_name' => '陈', 'phone' => '137']);
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-8801', 'title' => '报价', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-05',
            'data' => ['items' => [['name' => '镀液A', 'spec' => '20L', 'qty' => '3', 'unit' => '桶', 'price' => '100', 'amount' => '300']]],
        ]);
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'C-2026-8801', 'title' => '合同', 'customer_id' => $customer->id,
            'quotation_id' => $quote->id, 'issued_date' => '2026-08-06',
            'data' => ['items' => [['name' => '镀液A', 'spec' => '20L', 'qty' => '3', 'unit' => '桶', 'price' => '100', 'amount' => '300']]],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $contract->id])
            ->call('generateOrderFromContract');

        $order = Order::where('source_document_id', $contract->id)->first();
        $this->assertNotNull($order, '应生成销售订单');
        $this->assertEquals(Order::TYPE_SALE, $order->type);
        $this->assertEquals(Order::STATUS_DRAFT, $order->status, '生成的订单应为草稿');
        $this->assertEquals($customer->id, $order->customer_id, '应复制合同甲方为客户');
        $this->assertEquals('镀液A', $order->items->first()->product_name, '应复制明细');
        $this->assertEquals('300.00', $order->total_amount, '订单总额应等于明细合计');
    }

    public function test_合同重复生成订单幂等_只跳已有(): void
    {
        $customer = Customer::create(['name' => '幂等客户', 'contact_name' => '赵', 'phone' => '136']);
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'C-2026-9001', 'title' => '合同', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-06',
            'data' => ['items' => [['name' => 'P', 'spec' => '1', 'qty' => '1', 'unit' => '件', 'price' => '50', 'amount' => '50']]],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $contract->id])
            ->call('generateOrderFromContract');
        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $contract->id])
            ->call('generateOrderFromContract');

        $this->assertEquals(1, Order::where('source_document_id', $contract->id)->count(), '重复生成不应新建第二张订单');
    }

    public function test_完整业务链_报价单到结款入账(): void
    {
        // 把文档链 + 订单链串成一条：报价单 → 合同 → 销售订单 → 送货单 → 对账单 → 结款 → 收入入账
        $customer = Customer::create(['name' => '整链客户', 'address' => '佛山', 'contact_name' => '周', 'phone' => '135']);
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-9901', 'title' => '报价', 'customer_id' => $customer->id,
            'issued_date' => '2026-08-01',
            'data' => ['items' => [['name' => '镀液B', 'spec' => '10L', 'qty' => '5', 'unit' => '桶', 'price' => '60', 'amount' => '300']]],
        ]);
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'C-2026-9901', 'title' => '合同', 'customer_id' => $customer->id,
            'quotation_id' => $quote->id, 'issued_date' => '2026-08-02',
            'data' => ['items' => [['name' => '镀液B', 'spec' => '10L', 'qty' => '5', 'unit' => '桶', 'price' => '60', 'amount' => '300']]],
        ]);

        // 合同 → 销售订单（草稿）
        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $contract->id])
            ->call('generateOrderFromContract');
        $order = Order::where('source_document_id', $contract->id)->first();
        $this->assertNotNull($order);

        // 销售订单 → 生成送货单（草稿），再经由 DocumentForm 保存才会把订单推进到 shipped
        Livewire::test(\App\Livewire\OrderForm::class, ['id' => $order->id])->call('generateDelivery');
        $delivery = Document::where('type', 'delivery')->where('order_id', $order->id)->first();
        $this->assertNotNull($delivery, '应由销售订单生成送货单');
        // 在送货单表单里保存（真实 UI 流程：生成后会跳转送货单编辑页并保存）
        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])->call('save');
        $order->refresh();
        $this->assertEquals(Order::STATUS_SHIPPED, $order->status, '保存送货单后订单应推进到已发货');

        // 送货单保存时已自动推进 shipped；下面手动把订单设为已对账（走对账入口），再结款
        // 用对账单聚合：先建对账单草稿，关联客户，生成本期明细 → 推进 reconciled
        $statement = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-2026-9901', 'title' => '对账单 YD-2026-9901',
            'customer_id' => $customer->id, 'issued_date' => '2026-08-20',
            'data' => [
                'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
                'items' => [['order_no' => $order->order_no, 'name' => '镀液B', 'qty' => '5', 'amount' => '300.00']],
            ],
        ]);
        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])->call('save');
        $order->refresh();
        $this->assertEquals(Order::STATUS_RECONCILED, $order->status, '对账单保存应推进到已对账');

        // 标记已结款 → settled + 自动入账
        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])->call('settleStatement');
        $order->refresh();
        $this->assertEquals(Order::STATUS_SETTLED, $order->status);
        $this->assertDatabaseHas('sales_records', [
            'order_id' => $order->id, 'customer_id' => $customer->id, 'amount' => '300.00',
        ]);

        // 反向冲账：退回已结款 → reconciled + 收入记录冲销（验证整链可逆）
        $cmp = new \App\Livewire\Orders();
        $cmp->revoke($order->id);
        $order->refresh();
        $this->assertEquals(Order::STATUS_RECONCILED, $order->status);
        $this->assertEquals(0, \App\Models\SalesRecord::where('order_id', $order->id)->count(), '退回后收入应被冲销');
    }
}
