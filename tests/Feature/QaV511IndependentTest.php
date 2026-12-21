<?php

namespace Tests\Feature;

use App\Livewire\CustomerShow;
use App\Livewire\DocumentForm;
use App\Livewire\Documents;
use App\Livewire\Ledger;
use App\Livewire\Mobile\Home;
use App\Models\ConsumptionRecord;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Support\DocumentDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立验收（严过关）——v5.11.0：
 *  H1 新建单据直达流程页（空白草稿）、H2 支出明细全字段编辑、H3 进出存拖拽排序、H4 版本/规范。
 */
class QaV511IndependentTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = [
        'quotation' => 'Q',
        'contract'  => 'H',
        'delivery'  => 'S',
        'statement' => 'YD',
        'purchase'  => 'PO',
    ];

    private function makeCustomer(string $name = '流程客户', string $address = 'ADDR-A', ?string $shipping = 'SHIP-B'): Customer
    {
        $payload = [
            'name' => $name,
            'address' => $address,
            'contact_name' => '联系人甲',
            'phone' => '13900001111',
        ];
        if ($shipping !== null) {
            $payload['shipping_address'] = $shipping;
        }

        return Customer::create($payload);
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    // =====================================================================
    // H1 —— 新建单据直达流程页
    // =====================================================================

    /** H1-a：桌面 5 个启用类型新建入口 → 302 到 documents.edit(草稿 id)，草稿字段/编号/编辑页正确。 */
    public function test_h1_桌面五个启用类型新建入口均生成草稿并302跳编辑页(): void
    {
        $year = now()->year;

        foreach (['quotation', 'contract', 'delivery', 'statement', 'purchase'] as $type) {
            $before = Document::where('type', $type)->count();

            $resp = $this->get(route('documents.create', ['type' => $type]));
            $resp->assertStatus(302);

            $doc = Document::where('type', $type)->latest('id')->firstOrFail();
            $this->assertSame($before + 1, Document::where('type', $type)->count(), "{$type} 应新增 1 张草稿");
            $resp->assertRedirect(route('documents.edit', $doc->id));

            $this->assertSame($type, $doc->type);
            $this->assertMatchesRegularExpression(
                '/^' . self::PREFIX[$type] . '-' . $year . '-\d{4}$/',
                $doc->doc_no,
                "{$type} 草稿单号应符合 前缀-年-序号"
            );
            $this->assertNotEmpty($doc->title);
            $this->assertSame(now()->format('Y-m-d'), $doc->issued_date?->format('Y-m-d'));

            // 编辑页 200；非采购有流程条，采购不渲染
            $html = (string) $this->get(route('documents.edit', $doc->id))->assertOk()->getContent();
            if ($type === 'purchase') {
                $this->assertStringNotContainsString('业务流程步骤', $html, '采购订单不显示流程步骤条');
            } else {
                $this->assertStringContainsString('业务流程步骤', $html, "{$type} 编辑页应有流程步骤条");
            }
        }
    }

    /** H1-b：手机端 5 类型新建入口 → 302 mobile.documents.edit；停用/未知类型 404 且不落草稿。 */
    public function test_h1_手机新建入口302到手机编辑页_停用类型404不落草稿(): void
    {
        foreach (['quotation', 'contract', 'delivery', 'statement', 'purchase'] as $type) {
            $resp = $this->get(route('mobile.documents.create', ['type' => $type]));
            $resp->assertStatus(302);

            $doc = Document::where('type', $type)->latest('id')->firstOrFail();
            $resp->assertRedirect(route('mobile.documents.edit', $doc->id));

            $this->get(route('mobile.documents.edit', $doc->id))->assertOk();
        }

        foreach (['manual', 'msds', 'return'] as $disabled) {
            $before = Document::where('type', $disabled)->count();
            $this->get('/documents/create/' . $disabled)->assertNotFound();
            $this->get('/m/documents/create/' . $disabled)->assertNotFound();
            $this->assertSame($before, Document::where('type', $disabled)->count(), "停用类型 {$disabled} 不得落草稿");
        }
    }

    /** H1-c：草稿默认 data 与 DocumentForm 直接新建模式一致（同一来源无漂移）。 */
    public function test_h1_草稿默认数据与表单直接新建一致(): void
    {
        foreach (['quotation', 'contract', 'delivery', 'statement', 'purchase'] as $type) {
            $livewireData = Livewire::test(DocumentForm::class, ['type' => $type])->get('data');
            $draftData = DocumentDraft::create($type)->data;

            $this->assertSame(array_keys($livewireData), array_keys($draftData), "{$type} 默认字段集合应一致");
            $this->assertEquals($livewireData, $draftData, "{$type} 默认数据内容应一致");
        }

        // 关键默认值抽查
        $quotation = DocumentDraft::create('quotation');
        $this->assertSame('prepay_50', $quotation->data['payment']);

        $contract = DocumentDraft::create('contract');
        $this->assertSame(DocumentForm::DEFAULT_LEGAL_CLAUSES, $contract->data['legal_clauses']);

        $statement = DocumentDraft::create('statement');
        $this->assertSame(now()->startOfMonth()->format('Y-m-d'), $statement->data['period_start']);
        $this->assertSame(now()->endOfMonth()->format('Y-m-d'), $statement->data['period_end']);

        $purchase = DocumentDraft::create('purchase');
        $this->assertSame(DocumentDraft::defaultDisclaimer(), $purchase->data['remark']);
    }

    /** H1-d：?customer= 预填 —— 各类型映射正确（含 shipping 优先、purchase 供应商四字段）；不存在的客户不崩。 */
    public function test_h1_带customer参数按类型预填且不存在客户不崩(): void
    {
        $customer = $this->makeCustomer('预填客户', 'ADDR-A', 'SHIP-B');

        // quotation：customer_address 取 address（非 shipping）
        $this->get(route('documents.create', ['type' => 'quotation', 'customer' => $customer->id]))->assertStatus(302);
        $q = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $this->assertSame($customer->id, (int) $q->customer_id);
        $this->assertSame('预填客户', $q->data['customer_name']);
        $this->assertSame('ADDR-A', $q->data['customer_address']);
        $this->assertSame('联系人甲', $q->data['contact']);
        $this->assertSame('13900001111', $q->data['phone']);

        // delivery：customer_address 优先 shipping_address
        $this->get(route('documents.create', ['type' => 'delivery', 'customer' => $customer->id]))->assertStatus(302);
        $d = Document::where('type', 'delivery')->latest('id')->firstOrFail();
        $this->assertSame('预填客户', $d->data['customer_name']);
        $this->assertSame('SHIP-B', $d->data['customer_address'], 'delivery 的地址应优先 shipping_address');

        // statement：shipping 优先 + contact/phone
        $this->get(route('documents.create', ['type' => 'statement', 'customer' => $customer->id]))->assertStatus(302);
        $st = Document::where('type', 'statement')->latest('id')->firstOrFail();
        $this->assertSame('SHIP-B', $st->data['customer_address']);
        $this->assertSame('联系人甲', $st->data['customer_contact']);
        $this->assertSame('13900001111', $st->data['customer_phone']);

        // contract：party_a_*
        $this->get(route('documents.create', ['type' => 'contract', 'customer' => $customer->id]))->assertStatus(302);
        $ct = Document::where('type', 'contract')->latest('id')->firstOrFail();
        $this->assertSame('预填客户', $ct->data['party_a_name']);
        $this->assertSame('ADDR-A', $ct->data['party_a_address']);
        $this->assertSame('联系人甲', $ct->data['party_a_rep']);

        // purchase：供应商四字段
        $this->get(route('documents.create', ['type' => 'purchase', 'customer' => $customer->id]))->assertStatus(302);
        $pu = Document::where('type', 'purchase')->latest('id')->firstOrFail();
        $this->assertSame('预填客户', $pu->data['supplier_name']);
        $this->assertSame('联系人甲', $pu->data['supplier_contact']);
        $this->assertSame('13900001111', $pu->data['supplier_phone']);
        $this->assertSame('ADDR-A', $pu->data['supplier_address']);

        // 不存在的客户 id：不崩、不挂错客户
        $resp = $this->get(route('documents.create', ['type' => 'quotation', 'customer' => 999999]));
        $resp->assertStatus(302);
        $bad = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $this->assertNull($bad->customer_id, '不存在的客户不应挂上 customer_id');
        $this->assertSame('', $bad->data['customer_name']);

        // 非数字 customer 参数：按 integer() 返回 0 → 当未传处理
        $this->get(route('documents.create', ['type' => 'quotation', 'customer' => 'abc']))->assertStatus(302);
        $this->assertNull(Document::where('type', 'quotation')->latest('id')->firstOrFail()->customer_id);
    }

    /** H1-e：单号按当年已用最大序号 +1 递增，不重复。 */
    public function test_h1_草稿单号按当年最大序号递增(): void
    {
        $year = now()->year;

        $this->get(route('documents.create', ['type' => 'quotation']))->assertStatus(302);
        $first = Document::where('type', 'quotation')->latest('id')->firstOrFail();

        $this->get(route('documents.create', ['type' => 'quotation']))->assertStatus(302);
        $second = Document::where('type', 'quotation')->latest('id')->firstOrFail();

        $this->assertSame('Q-' . $year . '-0001', $first->doc_no);
        $this->assertSame('Q-' . $year . '-0002', $second->doc_no);
        $this->assertSame(
            2,
            Document::where('type', 'quotation')->distinct()->count('doc_no'),
            '草稿单号不得重复'
        );
    }

    /** H1-f：草稿在单据列表可见并可删除。 */
    public function test_h1_草稿在单据列表可见并可删除(): void
    {
        $this->get(route('documents.create', ['type' => 'delivery']))->assertStatus(302);
        $draft = Document::where('type', 'delivery')->latest('id')->firstOrFail();

        $this->get(route('documents.index'))->assertOk()->assertSee($draft->doc_no);

        Livewire::test(Documents::class)->call('delete', $draft->id);
        $this->assertNull(Document::find($draft->id), '草稿应可在单据列表删除');
    }

    /** H1-g：草稿进入编辑页保存后仍为同一张（不新建第二张、编号不变）。 */
    public function test_h1_草稿编辑保存不新建第二张且编号不变(): void
    {
        $customer = $this->makeCustomer('保存客户');
        $this->get(route('documents.create', ['type' => 'quotation', 'customer' => $customer->id]))->assertStatus(302);
        $draft = Document::where('type', 'quotation')->latest('id')->firstOrFail();

        $comp = Livewire::test(DocumentForm::class, ['id' => $draft->id])
            ->set('title', '草稿改标题')
            ->call('save');

        $comp->assertRedirect(route('documents.edit', $draft->id));

        $this->assertSame(1, Document::where('type', 'quotation')->count(), '保存草稿不得新建第二张');
        $fresh = $draft->fresh();
        $this->assertSame($draft->doc_no, $fresh->doc_no, '编号不应改变');
        $this->assertSame('草稿改标题', $fresh->title);
    }

    /** H1-h：入口链接指向 documents.create，且点一次即到流程页（dashboard / 单据生成 / 客户页）。 */
    public function test_h1_入口链接指向新建入口且一步到流程页(): void
    {
        $createUrl = route('documents.create', ['type' => 'quotation']);

        // 概览页：＋新建报价 指向 documents.create
        $this->get(route('dashboard'))->assertOk()->assertSee($createUrl, false);

        // 单据生成页：5 张卡仍指向 documents.create
        $docsIndex = (string) $this->get(route('documents.index'))->assertOk()->getContent();
        foreach (['quotation', 'contract', 'delivery', 'statement', 'purchase'] as $type) {
            $this->assertStringContainsString(route('documents.create', ['type' => $type]), $docsIndex);
        }

        // 客户页 5 个快捷按钮指向 documents.create（带 customer 参数）
        $customer = $this->makeCustomer('入口客户');
        $customerHtml = (string) $this->get(route('customers.show', $customer->id))->assertOk()->getContent();
        foreach (['quotation', 'delivery', 'contract', 'statement', 'purchase'] as $type) {
            $this->assertStringContainsString(
                route('documents.create', ['type' => $type, 'customer' => $customer->id]),
                $customerHtml
            );
        }

        // 一步到流程页：点该入口 → 302 → 跟随后是编辑页（含流程条）
        $this->followingRedirects()->get($createUrl)
            ->assertOk()
            ->assertSee('业务流程步骤');
    }

    // =====================================================================
    // H2 —— 支出明细全字段编辑
    // =====================================================================

    /** H2-a：支出明细行有编辑 + 删除两按钮（桌面与手机同一动作区）。 */
    public function test_h2_行内编辑与删除两按钮_桌面与手机(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'rent', 'product_name' => '房租',
            'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 500, 'affects_inventory' => false,
        ]);

        $desktop = Livewire::test(Ledger::class)->html();
        $this->assertStringContainsString('wire:click="openEditExpense(' . $rec->id . ')"', $desktop);
        $this->assertStringContainsString('wire:click="deleteExpense(' . $rec->id . ')"', $desktop);
        $this->assertStringContainsString('aria-label="编辑记录"', $desktop);

        $mobile = (string) $this->get(route('mobile.ledger'))->assertOk()->getContent();
        $this->assertStringContainsString('openEditExpense(' . $rec->id . ')', $mobile);
        $this->assertStringContainsString('deleteExpense(' . $rec->id . ')', $mobile);
    }

    /** H2-b：打开弹层回填全部字段（原材料 / 非原材料）。 */
    public function test_h2_打开弹层回填全部字段(): void
    {
        $raw = PurchaseRecord::create([
            'record_date' => '2026-12-05', 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 4, 'unit' => 'kg', 'unit_price' => 5, 'total' => 20, 'remark' => '备货', 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->assertSet('showEditExpenseModal', true)
            ->assertSet('edit_exp_date', '2026-12-05')
            ->assertSet('edit_exp_category', 'raw_material')
            ->assertSet('edit_exp_product', '硫酸')
            ->assertSet('edit_exp_qty', '4.00')
            ->assertSet('edit_exp_unit', 'kg')
            ->assertSet('edit_exp_price', '5.00')
            ->assertSet('edit_exp_amount', '20.00')
            ->assertSet('edit_exp_remark', '备货');

        $plain = PurchaseRecord::create([
            'record_date' => '2026-12-06', 'category' => 'daily', 'product_name' => '日用品',
            'qty' => 2, 'unit' => '个', 'unit_price' => 0, 'total' => 30, 'remark' => '杂项', 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $plain->id)
            ->assertSet('edit_exp_date', '2026-12-06')
            ->assertSet('edit_exp_category', 'daily')
            ->assertSet('edit_exp_product', '日用品')
            ->assertSet('edit_exp_qty', '2.00')
            ->assertSet('edit_exp_unit', '个')
            ->assertSet('edit_exp_price', '0.00')
            ->assertSet('edit_exp_amount', '30.00')
            ->assertSet('edit_exp_remark', '杂项');
    }

    /** H2-c：非原材料全字段编辑成功（含 0 元），unit_price=0 且不动库存。 */
    public function test_h2_非原材料全字段编辑成功且不动库存(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => '2026-12-01', 'category' => 'rent', 'product_name' => '房租',
            'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 500, 'remark' => '原备注', 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_date', '2026-12-03')
            ->set('edit_exp_product', '房租（新）')
            ->set('edit_exp_qty', '2')
            ->set('edit_exp_unit', '季')
            ->set('edit_exp_amount', '0')
            ->set('edit_exp_remark', '改后备注')
            ->call('saveEditExpense')
            ->assertHasNoErrors()
            ->assertSet('showEditExpenseModal', false);

        $rec->refresh();
        $this->assertSame('2026-12-03', $rec->record_date?->format('Y-m-d'));
        $this->assertSame('房租（新）', $rec->product_name);
        $this->assertEquals(2, (float) $rec->qty);
        $this->assertSame('季', $rec->unit);
        $this->assertEquals(0, (float) $rec->unit_price);
        $this->assertEquals(0, (float) $rec->total);
        $this->assertSame('改后备注', $rec->remark);
        $this->assertSame(0, (int) $rec->affects_inventory);
        $this->assertSame(0, Inventory::count(), '非原材料编辑不应生成库存');
    }

    /** H2-d：非原材料校验（负数金额 / 空品名 / 非法类别）报错且记录不变。 */
    public function test_h2_非原材料编辑校验失败记录不变(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => '2026-12-01', 'category' => 'daily', 'product_name' => '原品名',
            'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => 50, 'affects_inventory' => false,
        ]);

        // 负金额
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_amount', '-5')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_amount');

        // 空品名
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_product', '')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_product');

        // 非法类别（普通记录选历史兼容 code）
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_category', 'utilities')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_category');

        // 负数数量（非 raw）
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '-2')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_qty');

        $rec->refresh();
        $this->assertSame('原品名', $rec->product_name);
        $this->assertEquals(50, (float) $rec->total);
        $this->assertSame('daily', $rec->category);
    }

    /** H2-e：历史兼容类别（utilities）的记录可保持原类别保存。 */
    public function test_h2_历史类别记录可保存保持原类别(): void
    {
        $legacy = PurchaseRecord::create([
            'record_date' => '2026-12-02', 'category' => 'utilities', 'product_name' => '水电费',
            'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 30, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $legacy->id)
            ->set('edit_exp_amount', '123')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $legacy->refresh();
        $this->assertSame('utilities', $legacy->category, '历史类别应原样保留');
        $this->assertEquals(123, (float) $legacy->total);
    }

    /** H2-f：原材料改数量/单价 → total 与库存差额正确；stockRows 与首页库存同步反映。 */
    public function test_h2_原材料改数量单价_total与库存差额正确(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 4, 'unit' => 'kg', 'unit_price' => 5, 'total' => 20, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_qty', '6')
            ->set('edit_exp_price', '7')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $raw->refresh();
        $this->assertEquals(6, (float) $raw->qty);
        $this->assertEquals(7, (float) $raw->unit_price);
        $this->assertEquals(42, (float) $raw->total, 'total 应为 6×7=42');

        $inv = Inventory::where('product_name', '硫酸')->firstOrFail();
        $this->assertEquals(12, (float) $inv->qty, '10 - 4 + 6 = 12');

        // 进出存汇总反映
        $row = collect(Livewire::test(Ledger::class)->instance()->stockRows())->firstWhere('key', '硫酸');
        $this->assertEquals(6, (float) $row['in_qty']);
        $this->assertEquals(12, (float) $row['remaining']);

        // 首页库存速览反映
        $list = Livewire::test(Home::class)->viewData('stockList');
        $found = collect($list)->firstWhere('name', '硫酸');
        $this->assertEquals(12, (float) $found['qty']);
    }

    /** H2-g：原材料手改金额 → 反算单价且 total 取用户所见金额。 */
    public function test_h2_原材料手改金额反算单价(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 4, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 4, 'unit' => 'kg', 'unit_price' => 2, 'total' => 8, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_qty', '4')
            ->set('edit_exp_amount', '100')
            ->assertSet('editExpAmountOverridden', true)
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $raw->refresh();
        $this->assertEquals(100, (float) $raw->total);
        $this->assertEqualsWithDelta(25.0, (float) $raw->unit_price, 0.01, '100 ÷ 4 = 25');
    }

    /** H2-h：原材料换品名 → 旧库存扣回、旧空库存行清理、新库存加对。 */
    public function test_h2_原材料换品名_旧空行清理新库存增加(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_product', '盐酸')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertNull(Inventory::where('product_name', '硫酸')->first(), '旧品名归零且无引用应清理');
        $new = Inventory::where('product_name', '盐酸')->firstOrFail();
        $this->assertEquals(5, (float) $new->qty);
    }

    /** H2-i：原材料换品名，但旧品名仍有领料引用时不删库存行。 */
    public function test_h2_换品名但旧品名有领料引用时不删库存行(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        ConsumptionRecord::create([
            'record_date' => now()->toDateString(), 'product_name' => '硫酸', 'qty' => 1, 'unit' => 'kg',
        ]);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_product', '盐酸')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $old = Inventory::where('product_name', '硫酸')->first();
        $this->assertNotNull($old, '有领料引用时不得删库存行');
        $this->assertEquals(0, (float) $old->qty);
    }

    /** H2-j：非原材料已入库（affects=1）改数量 → 库存净变动正确。 */
    public function test_h2_非原材料已入库改数量净变动正确(): void
    {
        Inventory::create(['product_name' => '包装', 'qty' => 10, 'unit' => '个']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'package', 'product_name' => '包装',
            'qty' => 4, 'unit' => '个', 'unit_price' => 0, 'total' => 40, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '6')
            ->set('edit_exp_amount', '60')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame(1, (int) $rec->affects_inventory, '非原材料已入库应保持入库');
        $this->assertEquals(12, (float) Inventory::where('product_name', '包装')->first()->qty, '10 - 4 + 6 = 12');
    }

    /** H2-j2：非原材料已入库（affects=1）换品名 → 旧品名扣回（非零不删）、新品名加库存。 */
    public function test_h2_非原材料已入库改品名库存正确迁移(): void
    {
        Inventory::create(['product_name' => '包装', 'qty' => 10, 'unit' => '个']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'package', 'product_name' => '包装',
            'qty' => 4, 'unit' => '个', 'unit_price' => 0, 'total' => 40, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_product', '包装2')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('包装2', $rec->product_name);
        $this->assertSame(1, (int) $rec->affects_inventory);
        $old = Inventory::where('product_name', '包装')->first();
        $this->assertNotNull($old, '旧品名库存仍 >0，不应删除');
        $this->assertEquals(6, (float) $old->qty, '10 - 4 = 6');
        $this->assertEquals(4, (float) Inventory::where('product_name', '包装2')->first()->qty, '新品名应 +4');
    }

    /** H2-k：原材料改非原材料 → 旧库存回滚、affects_inventory 归 0。 */
    public function test_h2_原材料改非原材料_回滚库存并停入库(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_category', 'rent')
            ->set('edit_exp_amount', '10')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $raw->refresh();
        $this->assertSame('rent', $raw->category);
        $this->assertSame(0, (int) $raw->affects_inventory, '改非原材料后不应再入库');
        $this->assertNull(Inventory::where('product_name', '硫酸')->first(), '库存回滚归零且无引用 → 清理');
    }

    /** H2-l：非原材料（原未入库）改原材料 → 开始入库并加库存。 */
    public function test_h2_非入库非原材料改原材料_开始入库(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'rent', 'product_name' => '房租',
            'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 100, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_category', 'raw_material')
            ->set('edit_exp_qty', '2')
            ->set('edit_exp_price', '30')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('raw_material', $rec->category);
        $this->assertSame(1, (int) $rec->affects_inventory);
        $this->assertEquals(60, (float) $rec->total, '2×30=60');
        $inv = Inventory::where('product_name', '房租')->firstOrFail();
        $this->assertEquals(2, (float) $inv->qty);
    }

    /** H2-m：非原材料（已入库）改原材料 → 库存回滚旧量再入新量，正确定。 */
    public function test_h2_非原材料已入库改原材料_库存重新计算(): void
    {
        Inventory::create(['product_name' => '包装', 'qty' => 4, 'unit' => '个']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'package', 'product_name' => '包装',
            'qty' => 4, 'unit' => '个', 'unit_price' => 0, 'total' => 40, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_category', 'raw_material')
            ->set('edit_exp_qty', '3')
            ->set('edit_exp_price', '2')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('raw_material', $rec->category);
        $this->assertSame(1, (int) $rec->affects_inventory);
        $this->assertEquals(3, (float) Inventory::where('product_name', '包装')->first()->qty, '4 - 4 + 3 = 3');
    }

    /** H2-n：非原材料改数量为 0 → 不新增库存。 */
    public function test_h2_非原材料数量为0不入库(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'daily', 'product_name' => '日用',
            'qty' => 2, 'unit' => '个', 'unit_price' => 0, 'total' => 20, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '0')
            ->set('edit_exp_amount', '20')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertSame(0, Inventory::count(), '数量 0 不应建库存行');
    }

    /** H2-o：旧库存不足（小于旧数量）时 clamp 0，不崩。 */
    public function test_h2_旧库存不足时clamp0不崩(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 2, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_qty', '3')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        // max(0, 2 - 5) = 0, 再 +3 = 3
        $this->assertEquals(3, (float) Inventory::where('product_name', '硫酸')->first()->qty);
    }

    /** H2-p：关闭/取消弹层不改数据；删除仍回滚库存。 */
    public function test_h2_关闭弹层不改数据且删除仍回滚(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        $comp = Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_product', '改了但取消')
            ->call('closeEditExpenseModal')
            ->assertSet('showEditExpenseModal', false);

        $this->assertSame('硫酸', $raw->fresh()->product_name, '取消不应改数据');
        $this->assertEquals(5, (float) Inventory::where('product_name', '硫酸')->first()->qty);

        // 删除仍回滚
        Livewire::test(Ledger::class)->call('deleteExpense', $raw->id);
        $this->assertNull($raw->fresh());
        $this->assertEquals(0, (float) Inventory::where('product_name', '硫酸')->value('qty'));
    }

    /** H2-q：编辑弹层内的输入控件不带 text-xs / text-sm（窄屏字号规范）。 */
    public function test_h2_编辑弹层输入控件无text_xs_sm(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 1, 'unit' => 'kg', 'unit_price' => 2, 'total' => 2, 'affects_inventory' => false,
        ]);

        $html = Livewire::test(Ledger::class)->call('openEditExpense', $rec->id)->html();
        $this->assertStringContainsString('编辑支出记录', $html);

        // 逐个标签检查（排除 file: 变体）
        preg_match_all('/<(?:input|select|textarea)\b[^>]*>/s', $html, $m);
        foreach ($m[0] as $tag) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?<![\w:-])text-(?:xs|sm)(?![\w-])/',
                $tag,
                '编辑弹层输入控件不应带 text-xs / text-sm'
            );
        }
    }

    // =====================================================================
    // H3 —— 进出存拖拽排序
    // =====================================================================

    /** H3-a：进出存渲染 data-stock-list / data-stock-row / data-stock-id / 拖动柄。 */
    public function test_h3_进出存渲染拖拽数据属性与手柄(): void
    {
        $a = Inventory::create(['product_name' => '甲原料', 'qty' => 10, 'unit' => 'kg']);
        $b = Inventory::create(['product_name' => '乙原料', 'qty' => 8, 'unit' => 'kg']);

        $html = Livewire::test(Ledger::class)->html();

        $this->assertStringContainsString('data-stock-list', $html);
        $this->assertStringContainsString('data-stock-row', $html);
        $this->assertStringContainsString('data-stock-drag-handle', $html);
        $this->assertStringContainsString('data-stock-id="' . $a->id . '"', $html);
        $this->assertStringContainsString('data-stock-id="' . $b->id . '"', $html);
        $this->assertStringContainsString('拖动 ≡ 可调整顺序', $html, '有可拖行时应有提示文案');

        // 每个 data-stock-row 都带 data-stock-id
        $xp = $this->xpath($html);
        $rows = $xp->query('//*[@data-stock-row]');
        $this->assertGreaterThanOrEqual(2, $rows->length);
        foreach ($rows as $r) {
            $this->assertNotEmpty($r->getAttribute('data-stock-id'));
        }
    }

    /** H3-b：无 inventory_id 的历史行不给手柄、不带 data-stock-row；无库存行时不显示拖动提示。 */
    public function test_h3_历史行无手柄_无库存行时无拖动提示(): void
    {
        // 只有一条历史原材料支出（无对应 Inventory 行）
        PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '历史品',
            'qty' => 3, 'unit' => 'kg', 'unit_price' => 1, 'total' => 3,
        ]);

        $html = Livewire::test(Ledger::class)->html();
        $this->assertStringContainsString('data-stock-list', $html);
        $this->assertStringContainsString('历史品', $html);
        $this->assertStringNotContainsString('data-stock-row', $html, '无 inventory_id 的历史行不应可拖');
        $this->assertStringNotContainsString('data-stock-drag-handle', $html);
        $this->assertStringNotContainsString('拖动 ≡ 可调整顺序', $html);

        // 加一条有库存的行 → 有手柄 + 提示
        Inventory::create(['product_name' => '有库存品', 'qty' => 4, 'unit' => 'kg']);
        $html2 = Livewire::test(Ledger::class)->html();
        $this->assertStringContainsString('data-stock-drag-handle', $html2);
        $this->assertStringContainsString('拖动 ≡ 可调整顺序', $html2);
    }

    /** H3-c：Ledger::updateStockOrder 写 0..n-1，stockRows 顺序随之改变。 */
    public function test_h3_updateStockOrder写序号并改变进出存顺序(): void
    {
        $a = Inventory::create(['product_name' => '甲', 'qty' => 10]);
        $b = Inventory::create(['product_name' => '乙', 'qty' => 20]);
        $c = Inventory::create(['product_name' => '丙', 'qty' => 30]);

        Livewire::test(Ledger::class)->call('updateStockOrder', [$c->id, $a->id, $b->id]);

        $this->assertSame(0, (int) $c->fresh()->sort_order);
        $this->assertSame(1, (int) $a->fresh()->sort_order);
        $this->assertSame(2, (int) $b->fresh()->sort_order);

        $names = array_column(Livewire::test(Ledger::class)->instance()->stockRows(), 'name');
        $this->assertSame(['丙', '甲', '乙'], $names);
    }

    /** H3-d：updateStockOrder 空数组与非法值安全（不崩、不误改）。 */
    public function test_h3_updateStockOrder空数组与非法值安全(): void
    {
        $a = Inventory::create(['product_name' => '甲', 'qty' => 10]);
        $a->update(['sort_order' => 7]);

        // 空数组 → 无变化
        Livewire::test(Ledger::class)->call('updateStockOrder', []);
        $this->assertSame(7, (int) $a->fresh()->sort_order);

        // 非数字 / 不存在 id / 负数 → 不崩；有效 id 仍按过滤后的顺序落库
        Livewire::test(Ledger::class)->call('updateStockOrder', ['abc', null, -5, 999999, $a->id]);

        $this->assertSame(2, (int) $a->fresh()->sort_order, '过滤后甲排在第 3 位（index 2）');
        $this->assertSame(1, Inventory::count(), '不应凭空创建库存');
    }

    /** H3-e：首页排序 → 记账页进出存顺序同步。 */
    public function test_h3_首页排序后记账页顺序同步(): void
    {
        $x = Inventory::create(['product_name' => '甲', 'qty' => 10]);
        $y = Inventory::create(['product_name' => '乙', 'qty' => 20]);
        $z = Inventory::create(['product_name' => '丙', 'qty' => 30]);

        Livewire::test(Home::class)->call('updateStockOrder', [$z->id, $x->id, $y->id]);

        $names = array_column(Livewire::test(Ledger::class)->instance()->stockRows(), 'name');
        $this->assertSame(['丙', '甲', '乙'], $names);
    }

    /** H3-f：记账页排序 → 首页库存速览顺序同步（同一 sort_order）。 */
    public function test_h3_记账页排序后首页库存速览顺序同步(): void
    {
        $x = Inventory::create(['product_name' => '甲', 'qty' => 10]);
        $y = Inventory::create(['product_name' => '乙', 'qty' => 20]);
        $z = Inventory::create(['product_name' => '丙', 'qty' => 30]);

        Livewire::test(Ledger::class)->call('updateStockOrder', [$y->id, $z->id, $x->id]);

        $list = Livewire::test(Home::class)->viewData('stockList');
        $names = collect($list)->pluck('name')->all();
        $this->assertSame(['乙', '丙', '甲'], $names);
    }

    /** H3-g：Ledger 渲染根带 wire:id，且 data-stock-list 在其内部（app.js 用 closest([wire\\:id]) 找组件）。 */
    public function test_h3_渲染根wire_id与data_stock_list关系正确(): void
    {
        Inventory::create(['product_name' => '甲', 'qty' => 10]);

        $html = Livewire::test(Ledger::class)->html();
        $this->assertStringContainsString('wire:id="', $html, '组件根应有 wire:id');

        $xp = $this->xpath($html);
        $nodes = $xp->query('//*[@data-stock-list]');
        $this->assertGreaterThan(0, $nodes->length, '应有 data-stock-list 容器');

        $el = $nodes->item(0);
        $hasWireRoot = false;
        for ($cur = $el; $cur !== null; $cur = $cur->parentNode) {
            if ($cur instanceof \DOMElement && $cur->hasAttribute('wire:id')) {
                $hasWireRoot = true;
                break;
            }
        }
        $this->assertTrue($hasWireRoot, 'data-stock-list 必须位于带 wire:id 的组件根之内，否则 app.js 找不到组件');

        // 手柄必须位于 data-stock-list 内
        $this->assertGreaterThan(0, $xp->query('//*[@data-stock-list]//*[@data-stock-drag-handle]')->length);
    }

    // =====================================================================
    // H4 —— 版本 / 规范
    // =====================================================================

    /** H4-a：版本 5.11.0 / 2026-12-21 与 CHANGELOG 首条。 */
    public function test_h4_版本与变更记录(): void
    {
        $this->assertSame('5.11.0', (string) config('version.app'));
        $this->assertSame('2026-12-21', (string) config('version.released_at'));

        $changelog = (string) file_get_contents(base_path('VERSION-CHANGELOG.md'));
        $this->assertStringContainsString('- v5.11.0 (2026-12-21)', $changelog);
        $this->assertLessThan(
            strpos($changelog, '- v5.10.0 (2026-12-21)'),
            strpos($changelog, '- v5.11.0 (2026-12-21)')
        );
    }

    /** H4-b：全仓视图规范——无行内 @php(（既有 product-picker 除外）；表单控件无 text-xs/sm。 */
    public function test_h4_视图规范_无行内php与控件字号(): void
    {
        $views = resource_path('views');
        $inlinePhp = [];
        $badControls = [];

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views));
        foreach ($it as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $rel = str_replace($views . DIRECTORY_SEPARATOR, '', $file->getPathname());
            $src = (string) file_get_contents($file->getPathname());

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

        $unexpected = array_values(array_filter(
            $inlinePhp,
            fn ($p) => ! str_contains($p, 'products/partials/product-picker.blade.php')
        ));
        $this->assertSame([], $unexpected, '不应新增行内 @php( 写法');
        $this->assertSame([], $badControls, 'input/select/textarea 不应带 text-xs / text-sm');
    }
}
