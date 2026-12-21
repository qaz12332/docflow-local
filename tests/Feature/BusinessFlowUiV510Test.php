<?php

namespace Tests\Feature;

use App\Livewire\CustomerShow;
use App\Livewire\DocumentForm;
use App\Livewire\OrderForm;
use App\Livewire\Orders;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\SalesRecord;
use App\Support\FlowSteps;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.10.0：业务流转 UI 全量打磨。
 *
 * 覆盖：流程步骤条（FlowSteps + 组件）、保存后留在本单 / 返回来源 / 新窗口打印、
 * 单据生成按销售/采购分组、报价单一键生成销售合同、订单下一步直达、客户详情业务进度、
 * 菜单更名「附件与资料」、订单列表阶段标签与每行下一步。
 */
class BusinessFlowUiV510Test extends TestCase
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
            'unit_price' => '50.00', 'subtotal' => '100.00',
        ]);

        return $order;
    }

    // ================= 一、FlowSteps 纯逻辑 =================

    public function test_flow_steps_报价单链式推进到结款(): void
    {
        $customer = $this->makeCustomer();
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-0001', 'title' => '报价单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['name' => '镀液A', 'qty' => 1, 'price' => 10, 'amount' => 10]]],
        ]);

        // 只有报价单：quotation=current，其余 todo
        $steps = FlowSteps::forDocument($quote);
        $this->assertCount(6, $steps);
        $this->assertSame(['quotation', 'contract', 'order', 'delivery', 'statement', 'settled'], array_column($steps, 'key'));
        $this->assertSame('current', $steps[0]['state']);
        $this->assertNull($steps[0]['url']);
        foreach ([1, 2, 3, 4, 5] as $i) {
            $this->assertSame('todo', $steps[$i]['state'], $steps[$i]['key'] . ' 应为 todo');
        }

        // 生成合同 → contract=done + url
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'H-2026-0001', 'title' => '销售合同',
            'customer_id' => $customer->id, 'quotation_id' => $quote->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => []],
        ]);
        $steps = FlowSteps::forDocument($quote->fresh());
        $this->assertSame('done', $steps[1]['state']);
        $this->assertSame(route('documents.edit', $contract->id), $steps[1]['url']);
        $this->assertSame('todo', $steps[2]['state']);

        // 生成订单 → order=done + url
        $order = Order::create([
            'order_no' => 'XS-2026-0001', 'customer_id' => $customer->id,
            'source_document_id' => $contract->id,
            'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        $steps = FlowSteps::forDocument($quote->fresh());
        $this->assertSame('done', $steps[2]['state']);
        $this->assertSame(route('orders.edit', $order->id), $steps[2]['url']);
        $this->assertSame('todo', $steps[3]['state']);

        // 送货单
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-0001', 'title' => '送货单',
            'customer_id' => $customer->id, 'order_id' => $order->id,
            'issued_date' => now()->toDateString(), 'data' => ['items' => []],
        ]);
        $steps = FlowSteps::forDocument($quote->fresh());
        $this->assertSame('done', $steps[3]['state']);
        $this->assertSame(route('documents.edit', $delivery->id), $steps[3]['url']);
        $this->assertSame('todo', $steps[4]['state']);

        // 对账单 + 订单已对账
        $statement = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-2026-0001', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0001', 'amount' => '10.00']]],
        ]);
        $order->update(['status' => Order::STATUS_RECONCILED]);
        $steps = FlowSteps::forDocument($quote->fresh());
        $this->assertSame('done', $steps[4]['state']);
        $this->assertSame(route('documents.edit', $statement->id), $steps[4]['url']);
        $this->assertSame('todo', $steps[5]['state'], '仅已对账时结款应为 todo');

        // 已结款
        $order->update(['status' => Order::STATUS_SETTLED]);
        $steps = FlowSteps::forDocument($quote->fresh());
        $this->assertSame('done', $steps[5]['state']);
        $this->assertNull($steps[5]['url'], '结款步骤不给链接');
    }

    public function test_flow_steps_各类型页面当前步骤与返回链接(): void
    {
        $customer = $this->makeCustomer();

        // 采购单 / 采购订单 → 空数组
        $purchaseDoc = Document::create([
            'type' => 'purchase', 'doc_no' => 'PO-2026-0001', 'title' => '采购订单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        $this->assertSame([], FlowSteps::forDocument($purchaseDoc));

        $purchaseOrder = Order::create([
            'order_no' => 'CG-2026-0001', 'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        $this->assertSame([], FlowSteps::forOrder($purchaseOrder));

        // 合同页（带报价单）
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-0002', 'title' => '报价单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'H-2026-0002', 'title' => '销售合同',
            'customer_id' => $customer->id, 'quotation_id' => $quote->id,
            'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        $steps = FlowSteps::forDocument($contract);
        $this->assertSame('done', $steps[0]['state']);
        $this->assertSame(route('documents.edit', $quote->id), $steps[0]['url']);
        $this->assertSame('current', $steps[1]['state']);

        // 订单页（来源合同 → 报价单）
        $order = Order::create([
            'order_no' => 'XS-2026-0002', 'customer_id' => $customer->id,
            'source_document_id' => $contract->id,
            'type' => Order::TYPE_SALE, 'status' => Order::STATUS_SHIPPED,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        $steps = FlowSteps::forOrder($order);
        $this->assertSame('done', $steps[0]['state']);
        $this->assertSame('done', $steps[1]['state']);
        $this->assertSame(route('documents.edit', $contract->id), $steps[1]['url']);
        $this->assertSame('current', $steps[2]['state']);
        // shipped 但无送货单记录 → delivery=done 且无链接
        $this->assertSame('done', $steps[3]['state']);
        $this->assertNull($steps[3]['url']);

        // 送货单页（关联订单）
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-0002', 'title' => '送货单',
            'customer_id' => $customer->id, 'order_id' => $order->id,
            'issued_date' => now()->toDateString(), 'data' => ['items' => []],
        ]);
        $steps = FlowSteps::forDocument($delivery);
        $this->assertSame('done', $steps[0]['state']);
        $this->assertSame('done', $steps[1]['state']);
        $this->assertSame('done', $steps[2]['state']);
        $this->assertSame(route('orders.edit', $order->id), $steps[2]['url']);
        $this->assertSame('current', $steps[3]['state']);

        // 对账单页：按 items 的 order_no 反查
        $statement = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-2026-0002', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0002', 'amount' => '10.00']]],
        ]);
        $steps = FlowSteps::forDocument($statement);
        $this->assertSame('current', $steps[4]['state']);
        $this->assertSame('done', $steps[2]['state']);
        $this->assertSame(route('orders.edit', $order->id), $steps[2]['url']);
        $this->assertSame('todo', $steps[5]['state'], '订单未结款时 settled=todo');
    }

    public function test_flow_steps_findStatementForOrder_精确匹配订单号(): void
    {
        $customer = $this->makeCustomer('精确客户');

        $order = Order::create([
            'order_no' => 'XS-2026-0001', 'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE, 'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);

        // 只有前缀相似的对账单（XS-2026-00010）→ 不应误配
        Document::create([
            'type' => 'statement', 'doc_no' => 'YD-PREFIX', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-00010', 'amount' => '10.00']]],
        ]);
        $this->assertNull(FlowSteps::findStatementForOrder($order), '订单号必须精确匹配，不能 LIKE 模糊');

        // 其他客户的对账单（同号）不应命中
        $other = $this->makeCustomer('别的客户');
        Document::create([
            'type' => 'statement', 'doc_no' => 'YD-OTHER', 'title' => '对账单',
            'customer_id' => $other->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0001', 'amount' => '10.00']]],
        ]);
        $this->assertNull(FlowSteps::findStatementForOrder($order), '应按客户过滤');

        $exact = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-EXACT', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0001', 'amount' => '10.00']]],
        ]);
        $this->assertSame($exact->id, FlowSteps::findStatementForOrder($order)?->id);
    }

    public function test_流程步骤条在单据与订单页渲染_采购不渲染(): void
    {
        $customer = $this->makeCustomer();

        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'H-2026-0101', 'title' => '销售合同',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(), 'data' => [],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $contract->id])
            ->assertSee('流程进度')
            ->assertSeeHtml('aria-label="业务流程步骤"')
            ->assertSeeHtml('aria-current="step"');

        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0101', $customer);
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->assertSee('流程进度')
            ->assertSeeHtml('aria-label="业务流程步骤"')
            ->assertSeeHtml('aria-current="step"');

        // 采购单 / 采购订单不渲染步骤条
        $purchaseDoc = Document::create([
            'type' => 'purchase', 'doc_no' => 'PO-2026-0101', 'title' => '采购订单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        Livewire::test(DocumentForm::class, ['type' => 'purchase', 'id' => $purchaseDoc->id])
            ->assertDontSeeHtml('aria-label="业务流程步骤"');

        $purchaseOrder = Order::create([
            'order_no' => 'CG-2026-0101', 'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);
        Livewire::test(OrderForm::class, ['id' => $purchaseOrder->id])
            ->assertDontSeeHtml('aria-label="业务流程步骤"');
    }

    // ================= 二、保存后留在本单 / 返回来源 / 新窗口打印 =================

    public function test_单据保存后停留在本单详情页_手机端跳手机编辑页(): void
    {
        // 桌面新建保存 → documents.edit
        $component = Livewire::test(DocumentForm::class, ['type' => 'quotation'])->call('save');
        $doc = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $component->assertRedirect(route('documents.edit', $doc->id));
        $this->assertStringContainsString('已保存：' . $doc->doc_no, (string) session('notify'));

        // 桌面编辑保存 → 仍留本单
        Livewire::test(DocumentForm::class, ['id' => $doc->id])
            ->call('save')
            ->assertRedirect(route('documents.edit', $doc->id));

        // 手机端保存 → mobile.documents.edit
        $mobile = Livewire::test(DocumentForm::class, ['type' => 'quotation', 'mobile' => true])->call('save');
        $mobileDoc = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $mobile->assertRedirect(route('mobile.documents.edit', $mobileDoc->id));
    }

    public function test_保存并打印留在本页并提示打印路径_打印链接新窗口(): void
    {
        $component = Livewire::test(DocumentForm::class, ['type' => 'delivery'])->call('saveAndPrint');
        $doc = Document::where('type', 'delivery')->latest('id')->firstOrFail();

        $component->assertRedirect(route('documents.edit', $doc->id));
        $this->assertStringContainsString('已保存：' . $doc->doc_no, (string) session('notify'));
        $this->assertStringContainsString('打印 / 导出 PDF', (string) session('notify'));

        // 已保存 → 操作区出现新窗口打印链接
        Livewire::test(DocumentForm::class, ['id' => $doc->id])
            ->assertSeeHtml('href="' . route('documents.print', $doc->id) . '"')
            ->assertSeeHtml('target="_blank"')
            ->assertSee('打印 / 导出 PDF');

        // 新建未保存 → 不渲染打印链接（清掉上一笔保存的 flash，模拟新请求）
        session()->forget('notify');
        Livewire::test(DocumentForm::class, ['type' => 'delivery'])
            ->assertDontSee('打印 / 导出 PDF');
    }

    public function test_单据页头返回来源_送货单到订单_合同到报价单_默认单据列表(): void
    {
        $customer = $this->makeCustomer();

        // 默认：单据列表
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-0201', 'title' => '报价单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        Livewire::test(DocumentForm::class, ['type' => 'quotation', 'id' => $quote->id])
            ->assertSee('← 单据列表');

        // 合同 → 返回报价单
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'H-2026-0201', 'title' => '销售合同',
            'customer_id' => $customer->id, 'quotation_id' => $quote->id,
            'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        Livewire::test(DocumentForm::class, ['type' => 'contract', 'id' => $contract->id])
            ->assertSee('返回报价单 ' . $quote->doc_no)
            ->assertSeeHtml(route('documents.edit', $quote->id))
            ->assertSee('单据列表');

        // 送货单 → 返回订单
        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0201', $customer);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-0201', 'title' => '送货单',
            'customer_id' => $customer->id, 'order_id' => $order->id,
            'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->assertSee('返回订单 ' . $order->order_no)
            ->assertSeeHtml(route('orders.edit', $order->id))
            ->assertSee('单据列表');
    }

    // ================= 三、单据生成按流程分组 =================

    public function test_单据生成页按销售与采购分组并带步骤徽标(): void
    {
        $html = (string) $this->get(route('documents.index'))->assertOk()->getContent();

        $this->assertStringContainsString('销售流程', $html);
        $this->assertStringContainsString('采购流程', $html);
        $this->assertStringContainsString('按客户需求一路往下', $html);

        foreach (['第 1 步', '第 2 步', '第 3 步', '第 4 步'] as $badge) {
            $this->assertStringContainsString($badge, $html);
        }

        // 5 个 documents.create 链接仍在
        foreach (['quotation', 'contract', 'delivery', 'statement', 'purchase'] as $type) {
            $this->assertStringContainsString(route('documents.create', $type), $html, $type . ' 新建链接应保留');
        }
    }

    // ================= 四、报价单生成销售合同 + 订单下一步直达 =================

    public function test_报价单一键生成销售合同并复制字段(): void
    {
        $customer = $this->makeCustomer('合同客户');
        $quote = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-0301', 'title' => '报价单 Q-2026-0301',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => [
                'currency' => '¥',
                'payment' => 'monthly_30',
                'payment_custom' => '',
                'customer_name' => '甲方公司',
                'customer_address' => '甲方地址',
                'contact' => '张三',
                'items' => [
                    ['name' => '镀液A', 'spec' => '20L', 'qty' => '2', 'unit' => '桶', 'price' => '50', 'amount' => '100'],
                    ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => ''],
                ],
            ],
        ]);

        $component = Livewire::test(DocumentForm::class, ['type' => 'quotation', 'id' => $quote->id])
            ->call('generateContractFromQuotation');

        $contract = Document::where('type', 'contract')->where('quotation_id', $quote->id)->first();
        $this->assertNotNull($contract, '应由报价单生成销售合同');
        $component->assertRedirect(route('documents.edit', $contract->id));
        $this->assertStringContainsString('已根据报价单生成销售合同：', (string) session('notify'));

        $this->assertMatchesRegularExpression('/^H-\d{4}-\d{4}$/', $contract->doc_no);
        $this->assertSame('销售合同 ' . $contract->doc_no, $contract->title);
        $this->assertSame($customer->id, (int) $contract->customer_id);
        $this->assertSame('甲方公司', $contract->data['party_a_name']);
        $this->assertSame('甲方地址', $contract->data['party_a_address']);
        $this->assertSame('张三', $contract->data['party_a_rep']);
        $this->assertSame('monthly_30', $contract->data['payment']);
        $this->assertSame('¥', $contract->data['currency']);
        $this->assertCount(1, $contract->data['items'], '完全空白行应被去掉');
        $this->assertSame('镀液A', $contract->data['items'][0]['name']);
        $this->assertSame('100.00', $contract->data['items'][0]['amount']);
        $this->assertSame('100.00', $contract->data['total']);
        $this->assertSame(DocumentForm::DEFAULT_LEGAL_CLAUSES, $contract->data['legal_clauses']);

        // 默认法律条款与手工新建合同一致
        $manual = Livewire::test(DocumentForm::class, ['type' => 'contract']);
        $this->assertSame($contract->data['legal_clauses'], $manual->instance()->data['legal_clauses']);

        // 幂等：再点不新建，跳已有
        Livewire::test(DocumentForm::class, ['type' => 'quotation', 'id' => $quote->id])
            ->call('generateContractFromQuotation')
            ->assertRedirect(route('documents.edit', $contract->id));
        $this->assertSame(1, Document::where('type', 'contract')->where('quotation_id', $quote->id)->count());
    }

    public function test_报价单生成合同的未保存与非报价单类型报错(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->call('generateContractFromQuotation')
            ->assertHasErrors('docId');
        $this->assertSame(0, Document::where('type', 'contract')->count());

        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-0302', 'title' => '送货单',
            'issued_date' => now()->toDateString(), 'data' => [],
        ]);
        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $delivery->id])
            ->call('generateContractFromQuotation')
            ->assertHasErrors('docId');
        $this->assertSame(0, Document::where('type', 'contract')->count());
    }

    public function test_订单shipped与reconciled提示条带直达对账结款链接(): void
    {
        $customer = $this->makeCustomer('直达客户');

        // shipped → 去新建对账单
        $shipped = $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-0401', $customer);
        $shippedHtml = Livewire::test(OrderForm::class, ['id' => $shipped->id])->html();
        $this->assertStringContainsString('去新建对账单', $shippedHtml);
        $this->assertStringContainsString(route('documents.create', ['type' => 'statement', 'customer' => $customer->id]), $shippedHtml);

        // reconciled 无对账单 → 去新建对账单
        $reconciledNoStmt = $this->makeSaleOrder(Order::STATUS_RECONCILED, 'XS-2026-0402', $customer);
        $htmlNoStmt = Livewire::test(OrderForm::class, ['id' => $reconciledNoStmt->id])->html();
        $this->assertStringContainsString('去新建对账单', $htmlNoStmt);
        $this->assertStringNotContainsString('打开对账单去结款', $htmlNoStmt);

        // reconciled 有对账单 → 打开对账单去结款
        $stmt = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-2026-0402', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0402', 'amount' => '100.00']]],
        ]);
        $htmlWithStmt = Livewire::test(OrderForm::class, ['id' => $reconciledNoStmt->id])->html();
        $this->assertStringContainsString('打开对账单去结款', $htmlWithStmt);
        $this->assertStringContainsString(route('documents.edit', $stmt->id), $htmlWithStmt);
    }

    public function test_对账单标记结款成功后跳订单列表并入账(): void
    {
        $customer = $this->makeCustomer('结款跳转客户');
        $order = $this->makeSaleOrder(Order::STATUS_RECONCILED, 'XS-2026-0501', $customer);

        $statement = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-2026-0501', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0501', 'amount' => '100.00']]],
        ]);

        $component = Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])
            ->call('settleStatement');

        $component->assertRedirect(route('orders.index'));
        $this->assertStringContainsString('已标记结款', (string) session('notify'));
        $this->assertSame(Order::STATUS_SETTLED, $order->fresh()->status);
        $this->assertSame(1, SalesRecord::where('order_id', $order->id)->count());
    }

    // ================= 五、客户详情「业务进度」 =================

    public function test_客户详情业务进度_开送货单并幂等(): void
    {
        $customer = $this->makeCustomer('进度客户');

        // 无进行中订单 → 空提示
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('业务进度')
            ->assertSee('暂无进行中的销售订单。');

        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0601', $customer);

        // draft 无送货单 → 开送货单按钮
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('🚚 开送货单')
            ->assertSeeHtml('wire:click="generateDelivery(' . $order->id . ')"')
            ->assertSeeHtml('wire:confirm="根据订单 ' . $order->order_no . ' 生成送货单？"');

        $component = Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->call('generateDelivery', $order->id);

        $delivery = Document::where('type', 'delivery')->where('order_id', $order->id)->first();
        $this->assertNotNull($delivery, '应生成送货单');
        $component->assertRedirect(route('documents.edit', $delivery->id));

        // 已有送货单 → 打开送货单
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('打开送货单 ↗')
            ->assertDontSee('🚚 开送货单')
            ->assertSeeHtml(route('documents.edit', $delivery->id));

        // 幂等：再点跳已有，不新建
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->call('generateDelivery', $order->id)
            ->assertRedirect(route('documents.edit', $delivery->id));
        $this->assertSame(1, Document::where('type', 'delivery')->where('order_id', $order->id)->count());
    }

    public function test_客户详情业务进度_非本客户或非草稿被拒绝(): void
    {
        $customer = $this->makeCustomer('本客户');
        $other = $this->makeCustomer('别的客户');
        $order = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0602', $customer);

        // 非本客户 → firstOrFail 抛 ModelNotFound
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(CustomerShow::class, ['id' => $other->id])->call('generateDelivery', $order->id);
    }

    public function test_客户详情业务进度_已发货去对账_已对账去结款(): void
    {
        $customer = $this->makeCustomer('进度客户2');

        $shipped = $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-0603', $customer);
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('去对账 →')
            ->assertSeeHtml(route('documents.create', ['type' => 'statement', 'customer' => $customer->id]));

        // 已对账 + 有对账单 → 去结款 → 指向该对账单
        $reconciled = $this->makeSaleOrder(Order::STATUS_RECONCILED, 'XS-2026-0604', $customer);
        $statement = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-2026-0604', 'title' => '对账单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['order_no' => 'XS-2026-0604', 'amount' => '100.00']]],
        ]);
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('去结款 →')
            ->assertSeeHtml(route('documents.edit', $statement->id));

        // 已对账但无对账单 → 去对账
        $reconciled2 = $this->makeSaleOrder(Order::STATUS_RECONCILED, 'XS-2026-0605', $customer);
        $html = Livewire::test(CustomerShow::class, ['id' => $customer->id])->html();
        $this->assertStringContainsString('去结款 →', $html, '有对账单的已对账订单应给去结款');
        $this->assertStringContainsString('去对账 →', $html, '无对账单的已对账订单应给去对账');

        // 结款后不再列进行中
        $shipped->update(['status' => Order::STATUS_SETTLED]);
        $reconciled->update(['status' => Order::STATUS_SETTLED]);
        $reconciled2->update(['status' => Order::STATUS_SETTLED]);
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('暂无进行中的销售订单。');
    }

    // ================= 六、菜单与命名 =================

    public function test_菜单与页面文案更名为附件与资料(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('附件与资料')
            ->assertDontSee('文件资源');

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('附件与资料')
            ->assertSee('单据附件、客户证照、产品说明书 / SDS 等资料统一归档与发送')
            ->assertDontSee('文件资源');

        $email = (string) file_get_contents(resource_path('views/livewire/email-document.blade.php'));
        $this->assertStringContainsString('返回附件与资料', $email);
        $this->assertStringNotContainsString('返回文件资源', $email);
    }

    // ================= 七、订单列表阶段标签 + 每行下一步 =================

    public function test_订单列表阶段卡片可点击过滤(): void
    {
        $customer = $this->makeCustomer('列表客户');
        $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0701', $customer);
        $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-0702', $customer);

        $html = Livewire::test(Orders::class)->html();
        $this->assertStringContainsString('wire:click="$set(\'filterStatus\', \'shipped\')"', $html);
        $this->assertStringContainsString('wire:click="$set(\'filterStatus\', \'draft\')"', $html);

        // 行为：设置 filterStatus 后只留该状态订单
        $shippedOnly = Livewire::test(Orders::class)->set('filterStatus', 'shipped');
        $orders = $shippedOnly->viewData('orders');
        $this->assertCount(1, $orders);
        $this->assertSame('XS-2026-0702', $orders->first()->order_no);

        // 已选中状态下再次点击 → 回到全部（view 里按钮值应为空）
        $this->assertStringContainsString('wire:click="$set(\'filterStatus\', \'\')"', $shippedOnly->html());
    }

    public function test_订单列表每行按状态显示下一步按钮(): void
    {
        $customer = $this->makeCustomer('列表动作客户');

        $draftNoDelivery = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0801', $customer);

        $draftWithDelivery = $this->makeSaleOrder(Order::STATUS_DRAFT, 'XS-2026-0802', $customer);
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-0802', 'title' => '送货单',
            'order_id' => $draftWithDelivery->id, 'issued_date' => '2026-12-01', 'data' => ['items' => []],
        ]);

        $this->makeSaleOrder(Order::STATUS_SHIPPED, 'XS-2026-0803', $customer);
        $this->makeSaleOrder(Order::STATUS_RECONCILED, 'XS-2026-0804', $customer);
        $this->makeSaleOrder(Order::STATUS_SETTLED, 'XS-2026-0805', $customer);

        $purchaseDraft = Order::create([
            'order_no' => 'CG-2026-0806', 'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-12-01', 'total_amount' => '10.00',
        ]);

        $html = Livewire::test(Orders::class)->html();

        // draft 无送货单 → 🚚 送货
        $this->assertStringContainsString('wire:click="generateDelivery(' . $draftNoDelivery->id . ')"', $html);
        // draft 有送货单 → 送货单 ↗ 链接，无 generateDelivery
        $this->assertStringNotContainsString('wire:click="generateDelivery(' . $draftWithDelivery->id . ')"', $html);
        $this->assertStringContainsString('送货单 ↗', $html);
        $this->assertStringContainsString(route('documents.edit', $delivery->id), $html);
        // shipped → 去对账
        $this->assertStringContainsString('去对账', $html);
        // reconciled → 结款 + wire:confirm
        $this->assertStringContainsString('结款</button>', $html);
        $this->assertStringContainsString('确认将订单 XS-2026-0804 标记为已结款并自动入账？', $html);
        // purchase draft 保留推进 →
        $this->assertStringContainsString('wire:click="advance(' . $purchaseDraft->id . ')"', $html);
        $this->assertStringContainsString('推进 →', $html);

        // 按状态过滤单独验证：shipped 行不含「推进」、settled 行无推进类按钮
        $shippedOnly = Livewire::test(Orders::class)->set('filterStatus', 'shipped')->html();
        $this->assertStringContainsString('去对账', $shippedOnly);
        $this->assertStringNotContainsString('推进 →', $shippedOnly);

        $settledOnly = Livewire::test(Orders::class)->set('filterStatus', 'settled')->html();
        $this->assertStringNotContainsString('推进 →', $settledOnly);
        $this->assertStringNotContainsString('去对账', $settledOnly);
        $this->assertStringNotContainsString('结款</button>', $settledOnly);
    }

    /** v5.10.0 收尾：单据编辑页渲染 session notify（保存成功 / 结款失败等提示可见）。 */
    public function test_单据编辑页显示操作提示条(): void
    {
        $doc = \App\Models\Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-NOTIFY-001',
            'title' => '报价单 Q-NOTIFY-001',
            'issued_date' => '2026-12-21',
            'data' => ['items' => []],
        ]);

        $this->withSession(['notify' => '已保存：Q-NOTIFY-001'])
            ->get(route('documents.edit', $doc->id))
            ->assertOk()
            ->assertSee('已保存：Q-NOTIFY-001');
    }
}
