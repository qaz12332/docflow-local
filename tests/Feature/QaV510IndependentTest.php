<?php

namespace Tests\Feature;

use App\Livewire\CustomerShow;
use App\Livewire\DocumentForm;
use App\Livewire\Documents;
use App\Livewire\EmailDocument;
use App\Livewire\Files;
use App\Livewire\OrderForm;
use App\Livewire\Orders;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\SalesRecord;
use App\Support\FlowSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立验收（严过关）——v5.10.0「业务流转 UI 全量打磨」。
 *
 * 独立编写，不复用工程师的 BusinessFlowUiV510Test；覆盖 H1–H5：
 *  H1 FlowSteps + 步骤条渲染、H2 保存留本单/返回来源/新窗口打印、
 *  H3 报价单转合同 + 对账结款、H4 客户进度与订单列表与单据分组、H5 命名/构建/规范。
 */
class QaV510IndependentTest extends TestCase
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

    private function makeDoc(string $type, string $docNo, ?Customer $customer = null, array $data = [], array $extra = []): Document
    {
        return Document::create(array_merge([
            'type' => $type,
            'doc_no' => $docNo,
            'title' => $docNo,
            'customer_id' => $customer?->id,
            'issued_date' => now()->toDateString(),
            'data' => $data,
        ], $extra));
    }

    private function makeSaleOrder(string $no, Customer $customer, string $status = Order::STATUS_DRAFT, ?int $sourceDocId = null): Order
    {
        return Order::create([
            'order_no' => $no,
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => $status,
            'order_date' => '2026-12-01',
            'total_amount' => '100.00',
            'source_document_id' => $sourceDocId,
        ]);
    }

    private function makePurchaseOrder(string $no, Customer $customer, string $status = Order::STATUS_DRAFT): Order
    {
        return Order::create([
            'order_no' => $no,
            'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE,
            'status' => $status,
            'order_date' => '2026-12-01',
            'total_amount' => '50.00',
        ]);
    }

    private function quotationData(Customer $customer, ?array $items = null): array
    {
        return [
            'customer_name' => $customer->name,
            'customer_address' => $customer->address,
            'contact' => $customer->contact_name,
            'phone' => $customer->phone,
            'currency' => '¥',
            'payment' => 'prepay_50',
            'payment_custom' => '',
            'items' => $items ?? [
                ['name' => '镀液A', 'spec' => '20L', 'qty' => '2', 'unit' => '桶', 'price' => '50', 'amount' => '100'],
            ],
        ];
    }

    /** @return array<string, string> key => state */
    private function stateMap(array $steps): array
    {
        $out = [];
        foreach ($steps as $step) {
            $out[$step['key']] = $step['state'];
        }

        return $out;
    }

    /** @return array<string, ?string> key => url */
    private function urlMap(array $steps): array
    {
        $out = [];
        foreach ($steps as $step) {
            $out[$step['key']] = $step['url'];
        }

        return $out;
    }

    /** 从整页 HTML 中抠出步骤条 <nav> 片段。 */
    private function flowNav(string $html): string
    {
        if (preg_match('/<nav[^>]*aria-label="业务流程步骤".*?<\/nav>/s', $html, $m)) {
            return $m[0];
        }

        return '';
    }

    // =====================================================================
    // H1 —— FlowSteps 与步骤条
    // =====================================================================

    /** H1-a：报价单 → 合同 → 订单 → 送货单 → 对账单 → 结款 逐级推进（forDocument 链式）。 */
    public function test_h1_flowsteps_报价单全链路推进到结款(): void
    {
        $customer = $this->makeCustomer('链路客户');
        $quote = $this->makeDoc('quotation', 'Q-2026-0001', $customer);

        $this->assertSame([
            'quotation' => 'current', 'contract' => 'todo', 'order' => 'todo',
            'delivery' => 'todo', 'statement' => 'todo', 'settled' => 'todo',
        ], $this->stateMap(FlowSteps::forDocument($quote)));

        $contract = $this->makeDoc('contract', 'H-2026-0001', $customer, [], ['quotation_id' => $quote->id]);
        $steps = FlowSteps::forDocument($quote);
        $this->assertSame('done', $this->stateMap($steps)['contract']);
        $this->assertSame(route('documents.edit', $contract->id), $this->urlMap($steps)['contract']);
        $this->assertSame('todo', $this->stateMap($steps)['order']);

        $order = $this->makeSaleOrder('XS-2026-0001', $customer, Order::STATUS_DRAFT, $contract->id);
        $steps = FlowSteps::forDocument($quote);
        $this->assertSame('done', $this->stateMap($steps)['order']);
        $this->assertSame(route('orders.edit', $order->id), $this->urlMap($steps)['order']);
        $this->assertSame('todo', $this->stateMap($steps)['delivery'], '草稿无送货单时送货单应 todo');

        $delivery = $this->makeDoc('delivery', 'S-2026-0001', $customer, [], ['order_id' => $order->id]);
        $steps = FlowSteps::forDocument($quote);
        $this->assertSame('done', $this->stateMap($steps)['delivery']);
        $this->assertSame(route('documents.edit', $delivery->id), $this->urlMap($steps)['delivery']);

        $statement = $this->makeDoc('statement', 'YD-2026-0001', $customer, ['items' => [['order_no' => 'XS-2026-0001', 'amount' => '100.00']]]);
        $order->update(['status' => Order::STATUS_RECONCILED]);
        $steps = FlowSteps::forDocument($quote);
        $this->assertSame('done', $this->stateMap($steps)['statement']);
        $this->assertSame(route('documents.edit', $statement->id), $this->urlMap($steps)['statement']);
        $this->assertSame('todo', $this->stateMap($steps)['settled']);

        $order->update(['status' => Order::STATUS_SETTLED]);
        $this->assertSame('done', $this->stateMap(FlowSteps::forDocument($quote))['settled']);
    }

    /** H1-b：合同 / 送货单 / 对账单 / 订单页的当前步骤与上下游链接；采购订单返回空。 */
    public function test_h1_flowsteps_各类型当前步骤与上下游(): void
    {
        $customer = $this->makeCustomer('各页客户');
        $quote = $this->makeDoc('quotation', 'Q-2026-0101', $customer);
        $contract = $this->makeDoc('contract', 'H-2026-0101', $customer, [], ['quotation_id' => $quote->id]);

        // 合同页：quotation done（带链接）+ contract current + order todo
        $steps = FlowSteps::forDocument($contract);
        $this->assertSame('done', $this->stateMap($steps)['quotation']);
        $this->assertSame(route('documents.edit', $quote->id), $this->urlMap($steps)['quotation']);
        $this->assertSame('current', $this->stateMap($steps)['contract']);
        $this->assertSame('todo', $this->stateMap($steps)['order']);

        // 无报价单来源的合同：quotation 仍 todo
        $contract2 = $this->makeDoc('contract', 'H-2026-0102', $customer);
        $this->assertSame('todo', $this->stateMap(FlowSteps::forDocument($contract2))['quotation']);

        // 送货单页（订单来源链齐全）：delivery current，order/contract/quotation done
        $order = $this->makeSaleOrder('XS-2026-0101', $customer, Order::STATUS_SHIPPED, $contract->id);
        $delivery = $this->makeDoc('delivery', 'S-2026-0101', $customer, [], ['order_id' => $order->id]);
        $steps = FlowSteps::forDocument($delivery);
        $states = $this->stateMap($steps);
        $this->assertSame('current', $states['delivery']);
        $this->assertSame('done', $states['order']);
        $this->assertSame(route('orders.edit', $order->id), $this->urlMap($steps)['order']);
        $this->assertSame('done', $states['contract']);
        $this->assertSame('done', $states['quotation']);

        // 对账单页：statement current，按 items 的 order_no 反查订单 done
        $statement = $this->makeDoc('statement', 'YD-2026-0101', $customer, ['items' => [['order_no' => 'XS-2026-0101']]]);
        $steps = FlowSteps::forDocument($statement);
        $this->assertSame('current', $this->stateMap($steps)['statement']);
        $this->assertSame('done', $this->stateMap($steps)['order']);
        $this->assertSame(route('orders.edit', $order->id), $this->urlMap($steps)['order']);

        // 订单页（forOrder）
        $states = $this->stateMap(FlowSteps::forOrder($order));
        $this->assertSame('current', $states['order']);
        $this->assertSame('done', $states['contract']);
        $this->assertSame('done', $states['quotation']);
        $this->assertSame('done', $states['delivery']);

        // 采购订单：forOrder 返回空数组
        $purchase = $this->makePurchaseOrder('CG-2026-0101', $customer);
        $this->assertSame([], FlowSteps::forOrder($purchase));

        // 非销售流程的单据类型（如说明书）→ forDocument 也返回空数组
        $manual = $this->makeDoc('manual', 'PDS-2026-0101', $customer);
        $this->assertSame([], FlowSteps::forDocument($manual));
    }

    /** H1-c：findStatementForOrder 精确匹配（不误配前缀更长的单号）、客户过滤、最新优先。 */
    public function test_h1_findStatementForOrder_精确匹配_客户过滤_最新优先(): void
    {
        $customerA = $this->makeCustomer('对账客户A');
        $customerB = $this->makeCustomer('对账客户B');
        $order = $this->makeSaleOrder('XS-2026-0001', $customerA, Order::STATUS_RECONCILED);

        // 只含 XS-2026-00010 → 不能误配 XS-2026-0001
        $this->makeDoc('statement', 'YD-2026-0001', $customerA, ['items' => [['order_no' => 'XS-2026-00010']]]);
        $this->assertNull(FlowSteps::findStatementForOrder($order), 'XS-2026-00010 不得匹配 XS-2026-0001');

        // 他客对账单含同单号 → 客户过滤掉
        $this->makeDoc('statement', 'YD-2026-0002', $customerB, ['items' => [['order_no' => 'XS-2026-0001']]]);
        $this->assertNull(FlowSteps::findStatementForOrder($order), '他客对账单不匹配');

        // 本客、精确命中
        $stmt1 = $this->makeDoc('statement', 'YD-2026-0003', $customerA, ['items' => [['order_no' => 'XS-2026-0001']]]);
        $this->assertSame($stmt1->id, FlowSteps::findStatementForOrder($order)?->id);

        // 更新的对账单也含同单号 → 最新（id 最大）优先
        $stmt2 = $this->makeDoc('statement', 'YD-2026-0004', $customerA, [
            'items' => [['order_no' => 'XS-2026-0001'], ['order_no' => 'XS-2026-9999']],
        ]);
        $this->assertSame($stmt2->id, FlowSteps::findStatementForOrder($order)?->id, '多张命中取最新');
    }

    /** H1-d：forOrder 在 shipped 但无送货单时 delivery 记 done 但 url=null，页面渲染不报错。 */
    public function test_h1_forOrder_已发货无送货单_delivery为done无链接不报错(): void
    {
        $customer = $this->makeCustomer('无送货单客户');
        $order = $this->makeSaleOrder('XS-2026-0201', $customer, Order::STATUS_SHIPPED);

        $steps = FlowSteps::forOrder($order);
        $this->assertSame('done', $this->stateMap($steps)['delivery'], '已发货应视为已过送货环节');
        $this->assertNull($this->urlMap($steps)['delivery'], '无送货单记录时不给链接');

        $html = Livewire::test(OrderForm::class, ['id' => $order->id])->html();
        $nav = $this->flowNav($html);
        $this->assertNotSame('', $nav, '订单页应渲染步骤条');
        $this->assertStringContainsString('送货单', $nav);
        $this->assertSame(1, substr_count($html, 'aria-current="step"'), '仅当前一步带 aria-current');
    }

    /** H1-e：步骤条在报价单/合同/送货单/对账单/销售订单页渲染，采购订单不渲染。 */
    public function test_h1_步骤条在各类单据页渲染_采购订单不渲染(): void
    {
        $customer = $this->makeCustomer('渲染客户');
        $quote = $this->makeDoc('quotation', 'Q-2026-0301', $customer, $this->quotationData($customer));
        $contract = $this->makeDoc('contract', 'H-2026-0301', $customer, [], ['quotation_id' => $quote->id]);
        $order = $this->makeSaleOrder('XS-2026-0301', $customer, Order::STATUS_SHIPPED, $contract->id);
        $delivery = $this->makeDoc('delivery', 'S-2026-0301', $customer, [], ['order_id' => $order->id]);
        $statement = $this->makeDoc('statement', 'YD-2026-0301', $customer, ['items' => [['order_no' => 'XS-2026-0301']]]);

        // 报价单页：含合同（done）链接
        $quoteHtml = Livewire::test(DocumentForm::class, ['id' => $quote->id])->html();
        $this->assertStringContainsString('业务流程步骤', $quoteHtml);
        $this->assertSame(1, substr_count($quoteHtml, 'aria-current="step"'));
        $this->assertStringContainsString('href="' . route('documents.edit', $contract->id) . '"', $this->flowNav($quoteHtml));

        // 合同页：含报价单（done）链接
        $contractHtml = Livewire::test(DocumentForm::class, ['id' => $contract->id])->html();
        $this->assertStringContainsString('href="' . route('documents.edit', $quote->id) . '"', $this->flowNav($contractHtml));

        // 送货单页：含订单（done）链接
        $deliveryHtml = Livewire::test(DocumentForm::class, ['id' => $delivery->id])->html();
        $this->assertStringContainsString('href="' . route('orders.edit', $order->id) . '"', $this->flowNav($deliveryHtml));

        // 对账单页：含订单（done）链接
        $statementHtml = Livewire::test(DocumentForm::class, ['id' => $statement->id])->html();
        $this->assertStringContainsString('href="' . route('orders.edit', $order->id) . '"', $this->flowNav($statementHtml));

        // 销售订单页
        $orderHtml = Livewire::test(OrderForm::class, ['id' => $order->id])->html();
        $this->assertStringContainsString('业务流程步骤', $orderHtml);
        $this->assertStringContainsString('aria-current="step"', $orderHtml);

        // 采购订单页：不渲染步骤条
        $purchase = $this->makePurchaseOrder('CG-2026-0301', $customer);
        $purchaseHtml = Livewire::test(OrderForm::class, ['id' => $purchase->id])->html();
        $this->assertStringNotContainsString('业务流程步骤', $purchaseHtml);
    }

    /** H1-f：组件结构——current 带 aria-current、done 有 url 为 <a>、容器 flex-wrap 适配窄屏。 */
    public function test_h1_步骤条组件结构_current的aria_current与done链接(): void
    {
        $customer = $this->makeCustomer('结构客户');
        $quote = $this->makeDoc('quotation', 'Q-2026-0401', $customer);
        $contract = $this->makeDoc('contract', 'H-2026-0401', $customer, [], ['quotation_id' => $quote->id]);

        $html = Livewire::test(DocumentForm::class, ['id' => $contract->id])->html();
        $nav = $this->flowNav($html);

        $this->assertNotSame('', $nav);
        $this->assertStringContainsString('flex-wrap', $nav, '步骤条需可换行（窄屏不溢出）');
        $this->assertSame(1, substr_count($nav, 'aria-current="step"'), '恰好一个 current step');

        // done 的报价单是可点的 <a>
        $this->assertMatchesRegularExpression(
            '/<a href="' . preg_quote(route('documents.edit', $quote->id), '/') . '"[^>]*>/',
            $nav
        );
        // current 的是「销售合同」
        $this->assertMatchesRegularExpression('/aria-current="step"[^>]*>.*?销售合同/s', $nav);
        // 后续 todo 的「销售订单」也在（没有链接）
        $this->assertStringContainsString('销售订单', $nav);
        $this->assertStringContainsString('✓', $nav, 'done 步骤应带 ✓');
    }

    // =====================================================================
    // H2 —— 保存留本单 / 返回来源 / 新窗口打印
    // =====================================================================

    /** H2-a：新建保存 → documents.edit(新 id)；已有单据保存 → 同 id；flash 含已保存。 */
    public function test_h2_新建保存跳本单详情_已有单据保存跳同id(): void
    {
        $customer = $this->makeCustomer('保存客户');

        $comp = Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('selectedCustomerId', (string) $customer->id)
            ->call('save');

        $doc = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $comp->assertRedirect(route('documents.edit', $doc->id));
        $this->assertStringContainsString('已保存：' . $doc->doc_no, (string) session('notify'));

        // 编辑再保存 → 同一详情页
        Livewire::test(DocumentForm::class, ['id' => $doc->id])
            ->set('title', '改后的标题')
            ->call('save')
            ->assertRedirect(route('documents.edit', $doc->id));
        $this->assertSame('改后的标题', $doc->fresh()->title);
    }

    /** H2-b：手机端（mobile=true）保存 → mobile.documents.edit（新建与编辑一致）。 */
    public function test_h2_手机端保存跳手机编辑页(): void
    {
        $comp = Livewire::test(DocumentForm::class, ['type' => 'quotation', 'mobile' => true])->call('save');
        $doc = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $comp->assertRedirect(route('mobile.documents.edit', $doc->id));

        Livewire::test(DocumentForm::class, ['id' => $doc->id, 'mobile' => true])
            ->call('save')
            ->assertRedirect(route('mobile.documents.edit', $doc->id));
    }

    /** H2-c：v5.12.0 去掉「保存并打印」——只留「保存」且留在本单，打印走新窗口链接。 */
    public function test_h2_保存留在本单并保留打印链接(): void
    {
        $comp = Livewire::test(DocumentForm::class, ['type' => 'delivery'])->call('save');
        $doc = Document::where('type', 'delivery')->latest('id')->firstOrFail();

        $comp->assertRedirect(route('documents.edit', $doc->id));
        $this->assertStringNotContainsString(route('documents.print', $doc->id), (string) session('notify'));
        $this->assertStringContainsString('已保存：' . $doc->doc_no, (string) session('notify'));

        $source = (string) file_get_contents(resource_path('views/livewire/documents/form.blade.php'));
        $this->assertStringNotContainsString('wire:click="saveAndPrint"', $source);
        $this->assertStringContainsString('打印 / 导出 PDF', $source);
        $this->assertStringContainsString('target="_blank"', $source);
    }

    /** H2-d：打印链接 target=_blank 指向 documents.print，仅已保存单据存在（新建页不渲染）。 */
    public function test_h2_打印链接仅已保存显示且新窗口(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->assertDontSee('打印 / 导出 PDF');

        $customer = $this->makeCustomer('打印客户');
        $doc = $this->makeDoc('quotation', 'Q-2026-0501', $customer);

        $html = Livewire::test(DocumentForm::class, ['id' => $doc->id])->html();
        $this->assertStringContainsString('打印 / 导出 PDF', $html);
        $this->assertMatchesRegularExpression(
            '/<a href="' . preg_quote(route('documents.print', $doc->id), '/') . '"[^>]*target="_blank"/',
            $html
        );
    }

    /** H2-e：页头返回来源——送货单→订单、合同→报价单、默认→单据列表。 */
    public function test_h2_返回来源链接_送货单到订单_合同到报价单_默认列表(): void
    {
        $customer = $this->makeCustomer('返回客户');

        $quote = $this->makeDoc('quotation', 'Q-2026-0601', $customer);
        Livewire::test(DocumentForm::class, ['id' => $quote->id])
            ->assertSee('← 单据列表')
            ->assertSeeHtml(route('documents.index'));

        $contract = $this->makeDoc('contract', 'H-2026-0601', $customer, [], ['quotation_id' => $quote->id]);
        Livewire::test(DocumentForm::class, ['id' => $contract->id])
            ->assertSee('← 返回报价单 ' . $quote->doc_no)
            ->assertSeeHtml(route('documents.edit', $quote->id))
            ->assertSee('单据列表');

        $order = $this->makeSaleOrder('XS-2026-0601', $customer);
        $delivery = $this->makeDoc('delivery', 'S-2026-0601', $customer, [], ['order_id' => $order->id]);
        Livewire::test(DocumentForm::class, ['id' => $delivery->id])
            ->assertSee('← 返回订单 ' . $order->order_no)
            ->assertSeeHtml(route('orders.edit', $order->id));
    }

    /** H2-f：桌面与手机的新建/编辑页真实 HTTP GET 均 200（mount 新增 $mobile 参数无回归）。 */
    public function test_h2_真实HTTP访问桌面手机单据页均200(): void
    {
        $customer = $this->makeCustomer('HTTP客户');
        $comp = Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('selectedCustomerId', (string) $customer->id)
            ->call('save');
        $quote = Document::where('type', 'quotation')->latest('id')->firstOrFail();

        // v5.11.0：新建入口改为直接生成空白草稿并 302 到编辑页（编辑页仍 200）
        $this->get(route('documents.create', ['type' => 'quotation']))->assertRedirect();
        $this->get(route('documents.edit', $quote->id))->assertOk();
        $this->get(route('mobile.documents.create', ['type' => 'quotation']))->assertRedirect();
        $this->get(route('mobile.documents.edit', $quote->id))->assertOk();

        // 其它类型编辑页也 OK（mount 的 $type 与 $id 组合）
        foreach (['contract', 'delivery', 'statement'] as $type) {
            $doc = $this->makeDoc($type, strtoupper($type) . '-2026-0602', $customer, ['items' => []]);
            $this->get(route('documents.edit', $doc->id))->assertOk();
        }
    }

    // =====================================================================
    // H3 —— 报价单一键转合同 + 对账结款
    // =====================================================================

    /** H3-a：一键生成销售合同——字段/单号/明细/条款/跳转。 */
    public function test_h3_报价单一键生成合同_字段单号与跳转(): void
    {
        $customer = $this->makeCustomer('转合同客户', '惠州地址A');
        $quote = $this->makeDoc('quotation', 'Q-2026-1001', $customer, $this->quotationData($customer));

        $comp = Livewire::test(DocumentForm::class, ['id' => $quote->id])
            ->call('generateContractFromQuotation');

        $contract = Document::where('type', 'contract')->where('quotation_id', $quote->id)->firstOrFail();
        $comp->assertRedirect(route('documents.edit', $contract->id));
        $this->assertStringContainsString('已根据报价单生成销售合同', (string) session('notify'));

        $this->assertMatchesRegularExpression('/^H-\d{4}-\d{4}$/', $contract->doc_no);
        $this->assertSame($quote->id, (int) $contract->quotation_id);
        $this->assertSame($customer->id, (int) $contract->customer_id);

        $d = $contract->data;
        $this->assertSame($customer->name, $d['party_a_name']);
        $this->assertSame('惠州地址A', $d['party_a_address']);
        $this->assertSame('吴先生', $d['party_a_rep']);
        $this->assertSame('100.00', $d['total']);
        $this->assertCount(1, $d['items']);
        $this->assertSame('镀液A', $d['items'][0]['name']);
        $this->assertSame('20L', $d['items'][0]['spec']);
        $this->assertSame('2', (string) $d['items'][0]['qty']);
        $this->assertSame('桶', $d['items'][0]['unit']);
        $this->assertSame('100.00', $d['items'][0]['amount']);
        $this->assertSame(DocumentForm::DEFAULT_LEGAL_CLAUSES, $d['legal_clauses']);
        $this->assertNotEmpty($d['legal_clauses']);
        $this->assertStringContainsString('一、质量保证', $d['legal_clauses']);
    }

    /** H3-b：手工新建合同的默认法律条款与常量一致（同一份模板）。 */
    public function test_h3_手工新建合同默认条款与常量一致(): void
    {
        $data = Livewire::test(DocumentForm::class, ['type' => 'contract'])->get('data');
        $this->assertSame(DocumentForm::DEFAULT_LEGAL_CLAUSES, $data['legal_clauses']);
        $this->assertStringContainsString('四、其他约定', DocumentForm::DEFAULT_LEGAL_CLAUSES);
    }

    /** H3-c：生成合同幂等——再调只跳已有，不新建第二张。 */
    public function test_h3_生成合同幂等(): void
    {
        $customer = $this->makeCustomer('幂等转合同');
        $quote = $this->makeDoc('quotation', 'Q-2026-1101', $customer, $this->quotationData($customer));

        Livewire::test(DocumentForm::class, ['id' => $quote->id])->call('generateContractFromQuotation');
        $contract = Document::where('type', 'contract')->where('quotation_id', $quote->id)->firstOrFail();

        Livewire::test(DocumentForm::class, ['id' => $quote->id])
            ->call('generateContractFromQuotation')
            ->assertRedirect(route('documents.edit', $contract->id));

        $this->assertSame(1, Document::where('type', 'contract')->where('quotation_id', $quote->id)->count());
    }

    /** H3-d：未保存报价单 / 非报价单类型调用报错，不落库、不崩。 */
    public function test_h3_未保存与非报价单调用报错不落库(): void
    {
        $before = Document::count();

        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->call('generateContractFromQuotation')
            ->assertHasErrors('docId');
        $this->assertSame($before, Document::count(), '未保存报价单不得生成合同');

        $customer = $this->makeCustomer('非报价单');
        $delivery = $this->makeDoc('delivery', 'S-2026-1101', $customer, ['items' => []]);
        $before2 = Document::count();

        Livewire::test(DocumentForm::class, ['id' => $delivery->id])
            ->call('generateContractFromQuotation')
            ->assertHasErrors('docId');
        $this->assertSame($before2, Document::count(), '非报价单类型不得生成合同');
    }

    /** H3-e：空白明细行跳过、金额按数量×单价回填；全空时仍保留一行。 */
    public function test_h3_生成合同跳过空白行_金额回填_全空留一行(): void
    {
        $customer = $this->makeCustomer('空白行客户');
        $quote = $this->makeDoc('quotation', 'Q-2026-1201', $customer, $this->quotationData($customer, [
            ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => ''],
            ['name' => '镀液B', 'spec' => '5L', 'qty' => '3', 'unit' => '桶', 'price' => '20', 'amount' => ''],
            ['name' => '镀液C', 'spec' => '', 'qty' => '1', 'unit' => '桶', 'price' => '10', 'amount' => '10'],
        ]));

        Livewire::test(DocumentForm::class, ['id' => $quote->id])->call('generateContractFromQuotation');
        $contract = Document::where('type', 'contract')->where('quotation_id', $quote->id)->firstOrFail();
        $items = $contract->data['items'];
        $this->assertCount(2, $items, '空白明细行应被跳过');
        $this->assertSame('镀液B', $items[0]['name']);
        $this->assertSame('60.00', $items[0]['amount'], '未填金额应按 数量×单价 回填');
        $this->assertSame('10.00', $items[1]['amount']);
        $this->assertSame('70.00', $contract->data['total']);

        // 全空明细 → 仍留 1 行
        $quote2 = $this->makeDoc('quotation', 'Q-2026-1202', $customer, $this->quotationData($customer, [
            ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => ''],
        ]));
        Livewire::test(DocumentForm::class, ['id' => $quote2->id])->call('generateContractFromQuotation');
        $contract2 = Document::where('type', 'contract')->where('quotation_id', $quote2->id)->firstOrFail();
        $this->assertCount(1, $contract2->data['items']);
        $this->assertSame('', $contract2->data['items'][0]['name']);
    }

    /** H3-f：报价单 customer_id 为空但表单 selectedCustomerId 有值 → 合同正确挂客户。 */
    public function test_h3_报价单customer_id空但selectedCustomerId有值也能挂客户(): void
    {
        $customer = $this->makeCustomer('选中客户');
        $quote = $this->makeDoc('quotation', 'Q-2026-1301', null, $this->quotationData($customer));
        $this->assertNull($quote->customer_id);

        Livewire::test(DocumentForm::class, ['id' => $quote->id])
            ->set('selectedCustomerId', (string) $customer->id)
            ->call('generateContractFromQuotation');

        $contract = Document::where('type', 'contract')->where('quotation_id', $quote->id)->firstOrFail();
        $this->assertSame($customer->id, (int) $contract->customer_id);
    }

    /** H3-g：生成合同后，报价单页的步骤条合同变 done + 链接，且不再显示生成按钮。 */
    public function test_h3_生成后报价单页步骤条合同done且按钮消失(): void
    {
        $customer = $this->makeCustomer('步骤转合同');
        $quote = $this->makeDoc('quotation', 'Q-2026-1401', $customer, $this->quotationData($customer));

        Livewire::test(DocumentForm::class, ['id' => $quote->id])->call('generateContractFromQuotation');
        $contract = Document::where('type', 'contract')->where('quotation_id', $quote->id)->firstOrFail();

        $html = Livewire::test(DocumentForm::class, ['id' => $quote->id])->html();
        $this->assertStringContainsString('href="' . route('documents.edit', $contract->id) . '"', $this->flowNav($html));
        $this->assertStringContainsString('已生成合同', $html);
        $this->assertStringNotContainsString('wire:click="generateContractFromQuotation"', $html);
    }

    /** H3-h：对账单结款成功 → redirect orders.index、订单已结款、SalesRecord 已生成、flash。 */
    public function test_h3_对账单结款成功跳订单列表并入账(): void
    {
        $customer = $this->makeCustomer('结款客户');
        $order = $this->makeSaleOrder('XS-2026-1501', $customer, Order::STATUS_RECONCILED);
        $statement = $this->makeDoc('statement', 'YD-2026-1501', $customer, [
            'items' => [['order_no' => 'XS-2026-1501', 'amount' => '100.00']],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $statement->id])
            ->call('settleStatement')
            ->assertRedirect(route('orders.index'));

        $this->assertSame(Order::STATUS_SETTLED, $order->fresh()->status);
        $this->assertSame(1, SalesRecord::where('order_id', $order->id)->count(), '结款应自动入账');
        $this->assertStringContainsString('已标记结款', (string) session('notify'));
    }

    /** H3-i：结款的失败分支返回 null 不跳转、不误入账；flash 文案存在于源码中。 */
    public function test_h3_结款失败分支不跳转入账(): void
    {
        $src = (string) file_get_contents(app_path('Livewire/DocumentForm.php'));

        // 非对账单类型
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->call('settleStatement')
            ->assertNoRedirect();

        // 未保存对账单 → 不跳转；flash 文案应存在
        Livewire::test(DocumentForm::class, ['type' => 'statement'])
            ->call('settleStatement')
            ->assertNoRedirect();
        $this->assertStringContainsString('请先保存对账单，再标记结款', $src);

        $customer = $this->makeCustomer('失败客户');

        // 无明细 → 不跳转
        $stmt = $this->makeDoc('statement', 'YD-2026-1601', $customer, ['items' => []]);
        Livewire::test(DocumentForm::class, ['id' => $stmt->id])
            ->call('settleStatement')
            ->assertNoRedirect();
        $this->assertStringContainsString('对账单没有可结款的订单明细', $src);

        // 有明细但订单非「已对账」→ 不跳转、不结款、不产生收入记录
        $order = $this->makeSaleOrder('XS-2026-1601', $customer, Order::STATUS_SHIPPED);
        $stmt2 = $this->makeDoc('statement', 'YD-2026-1602', $customer, ['items' => [['order_no' => 'XS-2026-1601']]]);
        Livewire::test(DocumentForm::class, ['id' => $stmt2->id])
            ->call('settleStatement')
            ->assertNoRedirect();
        $this->assertStringContainsString('没有可结款的订单（需先对账为「已对账」）', $src);
        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->status, '未对账订单不得被结款');
        $this->assertSame(0, SalesRecord::count());
    }

    // =====================================================================
    // H4 —— 客户业务进度 / 订单列表 / 单据分组
    // =====================================================================

    /** H4-a：CustomerShow 业务进度——空态、草稿开送货单、幂等、打开送货单入口。 */
    public function test_h4_customershow_业务进度_空态_开送货单_幂等(): void
    {
        $customer = $this->makeCustomer('进度客户');
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('业务进度')
            ->assertSee('暂无进行中的销售订单。');

        $order = $this->makeSaleOrder('XS-2026-2001', $customer, Order::STATUS_DRAFT);
        $comp = Livewire::test(CustomerShow::class, ['id' => $customer->id]);
        $comp->assertSee('🚚 开送货单')
            ->assertSeeHtml('wire:click="generateDelivery(' . $order->id . ')"');

        $comp->call('generateDelivery', $order->id);
        $delivery = Document::where('type', 'delivery')->where('order_id', $order->id)->firstOrFail();
        $comp->assertRedirect(route('documents.edit', $delivery->id));

        // 已有送货单 → 打开送货单入口，不再显示开送货单按钮
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('打开送货单 ↗')
            ->assertSeeHtml(route('documents.edit', $delivery->id))
            ->assertDontSee('🚚 开送货单');

        // 幂等：再调不新建
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->call('generateDelivery', $order->id)
            ->assertRedirect(route('documents.edit', $delivery->id));
        $this->assertSame(1, Document::where('type', 'delivery')->where('order_id', $order->id)->count());
    }

    /** H4-b：CustomerShow::generateDelivery 对非本客户 / 非草稿 / 采购单均不误建（不得 500 落脏数据）。 */
    public function test_h4_customershow_generateDelivery_非法场景均拒绝(): void
    {
        $customer = $this->makeCustomer('本客户');
        $other = $this->makeCustomer('他客户');
        $draft = $this->makeSaleOrder('XS-2026-2101', $customer, Order::STATUS_DRAFT);

        // 非本客户（用别家客户页调本客户订单）
        $thrown = false;
        try {
            Livewire::test(CustomerShow::class, ['id' => $other->id])->call('generateDelivery', $draft->id);
        } catch (\Throwable $e) {
            $thrown = true;
        }
        $this->assertTrue($thrown, '非本客户调用应被拒绝');
        $this->assertSame(0, Document::count());

        // 非草稿
        $shipped = $this->makeSaleOrder('XS-2026-2102', $customer, Order::STATUS_SHIPPED);
        $thrown2 = false;
        try {
            Livewire::test(CustomerShow::class, ['id' => $customer->id])->call('generateDelivery', $shipped->id);
        } catch (\Throwable $e) {
            $thrown2 = true;
        }
        $this->assertTrue($thrown2, '非草稿订单不得开送货单');
        $this->assertSame(0, Document::count());

        // 采购单
        $purchase = $this->makePurchaseOrder('CG-2026-2103', $customer);
        $thrown3 = false;
        try {
            Livewire::test(CustomerShow::class, ['id' => $customer->id])->call('generateDelivery', $purchase->id);
        } catch (\Throwable $e) {
            $thrown3 = true;
        }
        $this->assertTrue($thrown3, '采购订单不得开送货单');
        $this->assertSame(0, Document::count());
    }

    /** H4-c：CustomerShow 进度行——shipped 去对账（携客户）、reconciled 有对账单去结款否则去对账、结款后空态。 */
    public function test_h4_customershow_进度行状态与链接(): void
    {
        $customer = $this->makeCustomer('状态进度客户');
        $shipped = $this->makeSaleOrder('XS-2026-2201', $customer, Order::STATUS_SHIPPED);

        // shipped → 去对账，目标为新建对账单并带 customer 参数
        $comp = Livewire::test(CustomerShow::class, ['id' => $customer->id]);
        $html = $comp->html();
        $this->assertStringContainsString('去对账 →', $html);
        $this->assertStringContainsString(
            route('documents.create', ['type' => 'statement', 'customer' => $customer->id]),
            $html
        );

        // reconciled 无对账单 → 去对账（不出现去结款）
        $reconciled = $this->makeSaleOrder('XS-2026-2202', $customer, Order::STATUS_RECONCILED);
        $html2 = Livewire::test(CustomerShow::class, ['id' => $customer->id])->html();
        $this->assertStringContainsString('去对账 →', $html2);
        $this->assertStringNotContainsString('去结款 →', $html2);

        // reconciled 有对账单 → 去结款 →，href 指向该对账单
        $stmt = $this->makeDoc('statement', 'YD-2026-2202', $customer, ['items' => [['order_no' => 'XS-2026-2202']]]);
        $html3 = Livewire::test(CustomerShow::class, ['id' => $customer->id])->html();
        $this->assertStringContainsString('去结款 →', $html3);
        $this->assertMatchesRegularExpression(
            '/href="' . preg_quote(route('documents.edit', $stmt->id), '/') . '"[^>]*>去结款 →/',
            $html3
        );

        // 全部结款 → 空态
        $shipped->update(['status' => Order::STATUS_SETTLED]);
        $reconciled->update(['status' => Order::STATUS_SETTLED]);
        Livewire::test(CustomerShow::class, ['id' => $customer->id])
            ->assertSee('暂无进行中的销售订单。');
    }

    /** H4-d：订单列表——4 张阶段卡可点击过滤（wire:click $set）、选中高亮、点回全部；原下拉筛选仍保留。 */
    public function test_h4_orders_index_阶段卡片可点击过滤与高亮(): void
    {
        $customer = $this->makeCustomer('阶段客户');
        $d = $this->makeSaleOrder('XS-2026-3001', $customer, Order::STATUS_DRAFT);
        $shipped = $this->makeSaleOrder('XS-2026-3002', $customer, Order::STATUS_SHIPPED);
        $reconciled = $this->makeSaleOrder('XS-2026-3003', $customer, Order::STATUS_RECONCILED);
        $settled = $this->makeSaleOrder('XS-2026-3004', $customer, Order::STATUS_SETTLED);

        $c = Livewire::test(Orders::class);
        $html = $c->html();
        foreach (['draft', 'shipped', 'reconciled', 'settled'] as $st) {
            $this->assertStringContainsString("\$set('filterStatus', '{$st}')", $html);
        }
        $this->assertStringNotContainsString('ring-2 ring-brand-500', $html, '未选中时无高亮');
        $this->assertStringContainsString('<select wire:model.live="filterStatus"', $html, '原状态下拉筛选应保留');

        // 模拟点阶段卡：设置 filterStatus
        $c->set('filterStatus', 'shipped');
        $ids = collect($c->viewData('orders')->items())->pluck('id')->all();
        $this->assertSame([$shipped->id], $ids);

        $html2 = $c->html();
        $this->assertStringContainsString('ring-2 ring-brand-500', $html2, '选中阶段应高亮');
        $this->assertStringContainsString("\$set('filterStatus', '')", $html2, '再点同一张卡回到全部');

        // 点回全部
        $c->set('filterStatus', '');
        $this->assertCount(4, $c->viewData('orders')->items());
    }

    /** H4-e：订单列表每行按状态给「下一步」按钮。 */
    public function test_h4_orders_index_每行按状态显示下一步按钮(): void
    {
        $customer = $this->makeCustomer('行按钮客户');
        $draftNoDoc = $this->makeSaleOrder('XS-2026-3101', $customer, Order::STATUS_DRAFT);
        $draftWithDoc = $this->makeSaleOrder('XS-2026-3102', $customer, Order::STATUS_DRAFT);
        $delivery = $this->makeDoc('delivery', 'S-2026-3102', $customer, [], ['order_id' => $draftWithDoc->id]);
        $shipped = $this->makeSaleOrder('XS-2026-3103', $customer, Order::STATUS_SHIPPED);
        $reconciled = $this->makeSaleOrder('XS-2026-3104', $customer, Order::STATUS_RECONCILED);
        $settled = $this->makeSaleOrder('XS-2026-3105', $customer, Order::STATUS_SETTLED);
        $purchase = $this->makePurchaseOrder('CG-2026-3106', $customer);

        $html = Livewire::test(Orders::class)->html();

        // sale draft 无送货单 → 🚚 送货
        $this->assertStringContainsString('wire:click="generateDelivery(' . $draftNoDoc->id . ')"', $html);
        // sale draft 有送货单 → 送货单 ↗ 链接
        $this->assertStringContainsString('送货单 ↗', $html);
        $this->assertStringContainsString(route('documents.edit', $delivery->id), $html);
        // sale shipped → 去对账（无推进按钮）
        $this->assertStringContainsString('去对账', $html);
        $this->assertStringContainsString(route('documents.create', ['type' => 'statement', 'customer' => $customer->id]), $html);
        $this->assertStringNotContainsString('wire:click="advance(' . $shipped->id . ')"', $html);
        // sale reconciled → 结款 + wire:confirm + advance
        $this->assertStringContainsString('wire:click="advance(' . $reconciled->id . ')"', $html);
        $this->assertStringContainsString('确认将订单 XS-2026-3104 标记为已结款', $html);
        // sale settled → 无 advance
        $this->assertStringNotContainsString('wire:click="advance(' . $settled->id . ')"', $html);
        // purchase → 保留「推进 →」
        $this->assertStringContainsString('wire:click="advance(' . $purchase->id . ')"', $html);
        $this->assertStringContainsString('title="推进状态"', $html);
    }

    /** H4-f：订单列表既有筛选/搜索/分页/回退/删除仍正常。 */
    public function test_h4_orders_index_既有功能未被破坏(): void
    {
        $c1 = $this->makeCustomer('检索甲');
        $c2 = $this->makeCustomer('检索乙');
        $o1 = $this->makeSaleOrder('XS-2026-3201', $c1, Order::STATUS_SHIPPED);
        $o2 = $this->makeSaleOrder('XS-2026-3202', $c2, Order::STATUS_RECONCILED);

        // 搜索
        $c = Livewire::test(Orders::class)->set('search', 'XS-2026-3201');
        $this->assertSame([$o1->id], collect($c->viewData('orders')->items())->pluck('id')->all());

        // 类型筛选
        $c = Livewire::test(Orders::class)->set('filterType', 'purchase');
        $this->assertCount(0, $c->viewData('orders')->items());

        // 回退
        Livewire::test(Orders::class)->call('revoke', $o1->id);
        $this->assertSame(Order::STATUS_DRAFT, $o1->fresh()->status);

        // 删除
        Livewire::test(Orders::class)->call('delete', $o2->id);
        $this->assertNull(Order::find($o2->id));

        // 分页 15/页
        for ($i = 1; $i <= 16; $i++) {
            $this->makeSaleOrder('XS-2026-P' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), $c1, Order::STATUS_DRAFT);
        }
        $page = Livewire::test(Orders::class)->viewData('orders');
        $this->assertSame(15, $page->perPage());
        $this->assertCount(15, $page->items());
    }

    /** H4-g：单据生成页按销售/采购分组 + 步骤徽标 + 5 个启用类型 create 链接都在。 */
    public function test_h4_documents_index_分组与徽标与五个入口链接(): void
    {
        $html = Livewire::test(Documents::class)->html();

        $this->assertStringContainsString('销售流程', $html);
        $this->assertStringContainsString('采购流程', $html);
        $this->assertLessThan(strpos($html, '采购流程'), strpos($html, '销售流程'), '销售流程组应排在采购流程前');

        foreach (['第 1 步', '第 2 步', '第 3 步', '第 4 步'] as $badge) {
            $this->assertStringContainsString($badge, $html);
        }

        foreach (['quotation', 'contract', 'delivery', 'statement', 'purchase'] as $type) {
            $this->assertStringContainsString(
                route('documents.create', ['type' => $type]),
                $html,
                "启用类型 {$type} 的新建入口必须存在"
            );
        }
    }

    /** H4-h：单据列表的类型筛选与删除仍正常（重构后列表逻辑未破）。 */
    public function test_h4_documents_index_筛选与删除仍可用(): void
    {
        $customer = $this->makeCustomer('单据列表客户');
        $q = $this->makeDoc('quotation', 'Q-2026-3301', $customer);
        $ct = $this->makeDoc('contract', 'H-2026-3301', $customer);

        $c = Livewire::test(Documents::class)->set('filterType', 'quotation');
        $docs = $c->viewData('documents');
        $this->assertCount(1, $docs);
        $this->assertSame($q->id, $docs->first()->id);

        Livewire::test(Documents::class)->call('delete', $ct->id);
        $this->assertNull(Document::find($ct->id));
    }

    // =====================================================================
    // H5 —— 命名 / 规范 / 版本
    // =====================================================================

    /** H5-a：侧栏与页面更名「附件与资料」，无「文件资源」残留；客户表单提示与邮件返回文案同步。 */
    public function test_h5_命名更名附件与资料(): void
    {
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('附件与资料')
            ->assertDontSee('文件资源');

        $this->get(route('files.index'))->assertOk()
            ->assertSee('附件与资料')
            ->assertDontSee('文件资源')
            ->assertSee('单据附件、客户证照、产品说明书 / SDS 等资料统一归档与发送');

        $customer = $this->makeCustomer('命名客户');
        $this->get(route('customers.edit', $customer->id))->assertOk()
            ->assertSee('保存后可在「附件与资料」中查看');

        $doc = $this->makeDoc('quotation', 'Q-2026-4001', $customer, ['customer_name' => $customer->name, 'items' => []]);
        Livewire::test(EmailDocument::class, ['document' => $doc])
            ->assertSee('返回附件与资料')
            ->assertDontSee('返回文件资源');
    }

    /** H5-b：Files 导出 CSV 文件名与日志描述更名为「附件与资料」。 */
    public function test_h5_files_导出CSV与日志更名为附件与资料(): void
    {
        $resp = Livewire::test(Files::class)->instance()->exportCsv();
        $disposition = (string) $resp->headers->get('content-disposition');
        $decoded = urldecode($disposition);
        $this->assertTrue(
            str_contains($disposition, '附件与资料') || str_contains($decoded, '附件与资料'),
            '导出文件名应含「附件与资料」: ' . $disposition
        );

        $this->assertTrue(
            ActivityLog::where('description', 'like', '%附件与资料%')->exists(),
            '导出日志应使用新名称'
        );
        $this->assertFalse(ActivityLog::where('description', 'like', '%文件资源%')->exists());
    }

    /** H5-c：全仓视图规范——无行内 @php(（既有 product-picker 除外）；表单控件不带 text-xs/sm（file: 变体不算）。 */
    public function test_h5_视图规范_无行内php与表单控件字号(): void
    {
        $views = resource_path('views');
        $inlinePhp = [];
        $badControls = [];

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views));
        foreach ($it as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $path = $file->getPathname();
            $rel = str_replace($views . DIRECTORY_SEPARATOR, '', $path);
            $src = (string) file_get_contents($path);

            if (str_contains($src, '@php(')) {
                $inlinePhp[] = $rel;
            }

            if (preg_match_all('/<(?:input|select|textarea)\b[^>]*>/s', $src, $m)) {
                foreach ($m[0] as $tag) {
                    if (preg_match('/(?<![\w:-])text-(?:xs|sm)(?![\w-])/', $tag)) {
                        $badControls[] = $rel;
                        break;
                    }
                }
            }
        }

        // 行内 @php( 只允许既有 product-picker（本次改动未引入新的）
        $unexpected = array_values(array_filter(
            $inlinePhp,
            fn ($p) => ! str_contains($p, 'products/partials/product-picker.blade.php')
        ));
        $this->assertSame([], $unexpected, '不应新增行内 @php( 写法');
        $this->assertSame([], $badControls, 'input/select/textarea 不应带 text-xs / text-sm');
    }

    /** H5-d：版本 5.12.0 / 2026-12-21 与 CHANGELOG 首条。 */
    public function test_h5_版本与变更记录(): void
    {
        $this->assertSame('5.12.0', (string) config('version.app'));
        $this->assertSame('2026-12-21', (string) config('version.released_at'));

        $changelog = (string) file_get_contents(base_path('VERSION-CHANGELOG.md'));
        $this->assertStringContainsString('- v5.10.0 (2026-12-21)', $changelog);
        $this->assertLessThan(
            strpos($changelog, '- v5.9.0 (2026-12-20)'),
            strpos($changelog, '- v5.10.0 (2026-12-21)'),
            'v5.10.0 应排在 v5.9.0 之前'
        );
    }
}
