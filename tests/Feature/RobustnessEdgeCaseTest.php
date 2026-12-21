<?php

namespace Tests\Feature;

use App\Livewire\CustomerShow;
use App\Livewire\Customers;
use App\Livewire\Dashboard;
use App\Livewire\DocumentForm;
use App\Livewire\Documents;
use App\Livewire\EmailDocument;
use App\Livewire\Files;
use App\Livewire\FinancialReport;
use App\Livewire\Ledger;
use App\Livewire\OrderForm;
use App\Livewire\Orders;
use App\Livewire\ProductForm;
use App\Livewire\Products;
use App\Livewire\Settings;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * 「运行时健壮性 / 逻辑漏洞」独立边界审查（QA 视角，不改源码）。
 *
 * 起因：OrderForm::updatedItems($value, string $key) 把 $key 写死为 string，
 * 而 Livewire 在「整包同步数组属性」时以 null 作 key 调用钩子，直接 TypeError 把表单打崩。
 * 说明既有体检漏掉了「运行时崩溃类」隐患，本文件用主动触发的方式复查同类问题：
 *
 *  A 组 updated/updating 钩子类型签名（整包同步 null key）
 *  B 组 数组键未防御（Undefined array key）
 *  C 组 null 解引用（模型/关系为 null）
 *  D 组 路由参数为 null / 返回类型声明与实际 return 不符
 *  E 组 边界数据（空明细、缺字段、未知类型、非法状态、空配置）
 *  F 组 增删明细行后再保存（整包同步回归）
 *
 * 每个用例都**主动 call()/set() 触发**，而不是只断言"没出错"。
 */
class RobustnessEdgeCaseTest extends TestCase
{
    use RefreshDatabase;

    // =====================================================================
    // A 组：updated/updating 钩子类型签名隐患（整包同步 null key）
    // =====================================================================

    /**
     * A0（防复发静态锁）：Livewire 总是以两个参数调用 updatedXxx / updatingXxx
     * （见 SupportLifecycleHooks::updateProperty：callHook($afterMethod, [$newValue, $keyAfterFirstDot])），
     * 且当属性被整包替换时 $keyAfterFirstDot === null、$newValue 也可能为 null。
     * 因此所有钩子的参数若声明了类型，必须允许 null。
     * 这是 OrderForm::updatedItems 那个 bug 的通用防复发锁：新增组件时自动覆盖。
     */
    public function test_A0_所有Livewire钩子的参数类型都允许null(): void
    {
        $violations = [];

        foreach (glob(app_path('Livewire') . '/*.php') as $file) {
            $class = 'App\\Livewire\\' . basename($file, '.php');
            if (! class_exists($class)) {
                continue;
            }
            $rc = new ReflectionClass($class);

            foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
                if ($m->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                if (! preg_match('/^updat(ed|ing)[A-Z]/', $m->getName())) {
                    continue;
                }

                foreach ($m->getParameters() as $idx => $p) {
                    if ($idx > 1) {
                        continue; // Livewire 只传 2 个参数
                    }
                    $type = $p->getType();
                    if (! $type instanceof ReflectionNamedType) {
                        continue; // 无类型声明 => 天然安全
                    }
                    if ($type->allowsNull()) {
                        continue;
                    }
                    $violations[] = sprintf(
                        '%s::%s() 第 %d 个参数 $%s 声明为 %s（不可为 null）—— Livewire 整包同步时会传 null，将抛 TypeError（%s:%d）',
                        $rc->getShortName(),
                        $m->getName(),
                        $idx + 1,
                        $p->getName(),
                        $type->getName(),
                        basename($file),
                        $m->getStartLine()
                    );
                }
            }
        }

        $this->assertSame([], $violations, "存在会被 Livewire 整包同步打崩的钩子签名：\n" . implode("\n", $violations));
    }

    /** A1：订单表单——整包同步 items（key=null）后立刻保存。已知 bug 的直接回归。 */
    public function test_A1_订单表单整包同步items不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->set('items', [
                ['product_id' => '', 'product_name' => '甲', 'spec' => '', 'qty' => '2', 'unit' => '件', 'unit_price' => '10', 'subtotal' => '20.00', 'remark' => ''],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('order_items', ['product_name' => '甲']);
    }

    /** A2：整行替换（key = "0"，不含点）——updatedItems 的另一条分支。 */
    public function test_A2_订单表单整行替换key无点不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->set('items.0', ['product_id' => '', 'product_name' => '乙', 'spec' => '', 'qty' => '3', 'unit' => '桶', 'unit_price' => '5', 'subtotal' => '0.00', 'remark' => ''])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('order_items', ['product_name' => '乙']);
    }

    /** A3：单据表单的数组属性 data / printSettings 整包同步。 */
    public function test_A3_单据表单data整包同步不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('data', [
                'currency' => '¥',
                'items' => [['name' => '产品A', 'spec' => '', 'qty' => '1', 'unit' => '件', 'price' => '9', 'amount' => '']],
            ])
            ->set('printSettings', ['paper_size' => 'A5'])
            ->call('save');

        $this->assertDatabaseHas('documents', ['type' => 'quotation']);
    }

    /** A4：字符串键（非连续索引）的 items 整包同步——前端 splice 后可能出现。 */
    public function test_A4_订单表单非连续索引items不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->set('items', [
                2 => ['product_id' => '', 'product_name' => '丙', 'spec' => '', 'qty' => '1', 'unit' => '', 'unit_price' => '7', 'subtotal' => '', 'remark' => ''],
                5 => ['product_id' => '', 'product_name' => '丁', 'spec' => '', 'qty' => '1', 'unit' => '', 'unit_price' => '3', 'subtotal' => '', 'remark' => ''],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('order_items', ['product_name' => '丙']);
        $this->assertDatabaseHas('order_items', ['product_name' => '丁']);
    }

    // =====================================================================
    // B 组：数组键未防御（Undefined array key）
    // =====================================================================

    /** B1：明细行缺字段（只有 product_name），保存时逐个 $it['xxx'] 是否崩。 */
    public function test_B1_订单明细行缺字段保存不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->set('items', [['product_name' => '缺字段行']])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('order_items', ['product_name' => '缺字段行']);
    }

    /** B2：改缺字段行的 qty，触发 updatedItems 里的 subtotal 重算。 */
    public function test_B2_订单明细缺unit_price时改qty不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->set('items', [['product_name' => '半行']])
            ->set('items.0.qty', '4')
            ->call('save')
            ->assertHasNoErrors();
    }

    /** B3：报价单明细缺 price / qty，computeTotals 是否崩。 */
    public function test_B3_报价单明细缺字段计算合计不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('data.items', [['name' => '只有名字']])
            ->call('save');

        $doc = Document::where('type', 'quotation')->first();
        $this->assertNotNull($doc);
        $this->assertSame('0.00', $doc->data['total'] ?? null, '缺 qty/price 的行应按 0 计入合计，而不是崩溃或 null');
    }

    /** B4：对账单明细缺 order_no，对账 / 结款联动是否崩。 */
    public function test_B4_对账单明细缺order_no结款不崩(): void
    {
        $c = Customer::create(['name' => '缺号客户']);
        $doc = Document::create([
            'type' => 'statement', 'doc_no' => 'YD-EDGE-1', 'title' => '对账单',
            'customer_id' => $c->id, 'issued_date' => '2026-08-05',
            'data' => ['items' => [['name' => '无单号行', 'qty' => '1']]],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'statement', 'id' => $doc->id])
            ->call('save')
            ->call('settleStatement')
            ->assertHasNoErrors();
    }

    /** B5：历史 / 脏数据文档（data 为空数组）在各类型编辑页能否打开。 */
    public function test_B5_空data文档各类型编辑页可渲染(): void
    {
        foreach (['quotation', 'delivery', 'contract', 'statement', 'manual', 'msds', 'purchase'] as $type) {
            $doc = Document::create([
                'type' => $type, 'doc_no' => strtoupper($type) . '-EMPTY',
                'title' => $type, 'issued_date' => '2026-08-01', 'data' => [],
            ]);

            Livewire::test(DocumentForm::class, ['id' => $doc->id])
                ->assertOk();
        }
    }

    /** B6：data 为 NULL 的文档，Files 一键生成订单是否崩。 */
    public function test_B6_data为null的送货单生成订单不崩(): void
    {
        $doc = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-NULLDATA', 'title' => '送货单',
            'issued_date' => '2026-08-01', 'data' => null,
        ]);

        Livewire::test(Files::class)->call('createOrderFromDoc', $doc->id);

        $this->assertDatabaseHas('orders', ['source_document_id' => $doc->id]);
    }

    /** B7：对账单缺 period_start / period_end 时生成对账明细。 */
    public function test_B7_对账单缺周期生成明细不崩(): void
    {
        $c = Customer::create(['name' => '无周期客户']);
        Order::create([
            'order_no' => 'XS-EDGE-B7', 'customer_id' => $c->id, 'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_SHIPPED, 'order_date' => '2026-08-01',
            'delivery_date' => '2026-08-02', 'total_amount' => '10.00',
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'statement'])
            ->set('selectedCustomerId', $c->id)
            ->set('data.period_start', null)
            ->set('data.period_end', null)
            ->call('generateStatementItems')
            ->assertHasNoErrors();
    }

    // =====================================================================
    // C 组：null 解引用（模型 / 关系为 null）
    // =====================================================================

    /** C1：客户被删除（软删）后，各列表 / 详情页仍能渲染。 */
    public function test_C1_客户被删除后各页面不崩(): void
    {
        $c = Customer::create(['name' => '将被删客户', 'email' => 'x@y.com']);
        $order = Order::create([
            'order_no' => 'XS-EDGE-C1', 'customer_id' => $c->id, 'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED, 'order_date' => '2026-08-01',
            'reconcile_date' => '2026-08-02', 'total_amount' => '100.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '100', 'subtotal' => '100']);
        $doc = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-EDGE-C1', 'title' => '送货单',
            'customer_id' => $c->id, 'issued_date' => '2026-08-01', 'data' => ['items' => []],
        ]);

        $c->delete(); // 软删除

        Livewire::test(Dashboard::class)->assertOk();
        Livewire::test(Orders::class)->assertOk();
        Livewire::test(Ledger::class)->assertOk();
        Livewire::test(Files::class)->assertOk();
        Livewire::test(Documents::class)->assertOk();
        Livewire::test(Customers::class)->assertOk();
        Livewire::test(DocumentForm::class, ['id' => $doc->id])->assertOk();
        Livewire::test(OrderForm::class, ['id' => $order->id])->assertOk();
        $this->get('/documents/' . $doc->id . '/print')->assertOk();
    }

    /** C2：客户被删除后，编辑并保存该订单（customer_id 仍指向已删客户）。 */
    public function test_C2_客户被删除后订单仍可保存(): void
    {
        $c = Customer::create(['name' => '删后保存客户']);
        $order = Order::create([
            'order_no' => 'XS-EDGE-C2', 'customer_id' => $c->id, 'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT, 'order_date' => '2026-08-01', 'total_amount' => '10.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '10', 'subtotal' => '10']);
        $c->delete();

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('remark', '客户已删仍要能改备注')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'remark' => '客户已删仍要能改备注']);
    }

    /** C3：无客户的文档进入邮件页（$document->customer 为 null）。 */
    public function test_C3_无客户文档邮件页不崩(): void
    {
        $doc = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-EDGE-C3', 'title' => '报价单',
            'issued_date' => '2026-08-01', 'data' => ['items' => []],
        ]);

        Livewire::test(EmailDocument::class, ['document' => $doc])
            ->assertOk()
            ->assertSet('to', '');
    }

    /** C4：产品被删除后（order_items.product_id 悬空），仪表盘产品 Top5 与订单页。 */
    public function test_C4_产品被删除后仪表盘与订单页不崩(): void
    {
        $p = Product::create(['name' => '待删产品', 'code' => 'P-DEL', 'price' => '20']);
        $order = Order::create([
            'order_no' => 'XS-EDGE-C4', 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_SETTLED,
            'order_date' => '2026-08-01', 'settle_date' => '2026-08-02', 'total_amount' => '20.00',
        ]);
        $order->items()->create(['product_id' => $p->id, 'product_name' => '待删产品', 'qty' => 1, 'unit' => '件', 'unit_price' => '20', 'subtotal' => '20']);

        Livewire::test(Products::class)->call('delete', $p->id);

        Livewire::test(Dashboard::class)->assertOk();
        Livewire::test(OrderForm::class, ['id' => $order->id])->assertOk();
    }

    /** C5：不存在的客户详情页应 404，不应 500。 */
    public function test_C5_不存在客户详情页返回404(): void
    {
        $this->get('/customers/999999')->assertNotFound();
    }

    // =====================================================================
    // D 组：路由参数为 null / 返回类型声明
    // =====================================================================

    /**
     * D1：新建合同（尚未保存，docId=null）点「由合同生成订单」。
     * 与已修复的 OrderForm::generateDelivery 完全同款隐患：
     * route('documents.edit', null) 会抛 UrlGenerationException → 500。
     */
    public function test_D1_未保存合同点生成订单不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'contract'])
            ->call('generateOrderFromContract');

        $this->assertSame(0, Order::count(), '未保存的合同不应生成订单');
    }

    /** D2：新建送货单（未保存）点「由送货单生成订单」。同款隐患。 */
    public function test_D2_未保存送货单点生成订单不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'delivery'])
            ->call('generateOrderFromDelivery');

        $this->assertSame(0, Order::count(), '未保存的送货单不应生成订单');
    }

    /** D3：类型不匹配时的提前 return 分支（新建报价单误调合同生成方法）。 */
    public function test_D3_类型不匹配时生成订单不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->call('generateOrderFromContract');

        $this->assertSame(0, Order::count());
    }

    /** D4：新建订单未保存点「生成送货单」（已修复项的回归锁）。 */
    public function test_D4_未保存订单点生成送货单不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->call('generateDelivery')
            ->assertHasErrors('orderId');

        $this->assertSame(0, Document::where('type', 'delivery')->count());
    }

    // =====================================================================
    // E 组：边界数据 / 未知类型 / 非法状态
    // =====================================================================

    /**
     * E1：未知（或已下线）单据类型的编辑页。
     * documents/form.blade.php 第 12 行 @include(config("document_types.types.{$type}.form_view"))
     * 在类型未注册时 config() 返回 null → @include(null)。
     * 入口真实存在：文件资源页 / 单据列表页对任意 documents 记录都渲染「编辑」链接。
     */
    public function test_E1_未知类型文档编辑页不崩(): void
    {
        $doc = Document::create([
            'type' => 'pds', 'doc_no' => 'PDS-EDGE-E1', 'title' => '产品说明书（历史类型）',
            'issued_date' => '2026-08-01', 'data' => [],
        ]);

        Livewire::test(DocumentForm::class, ['id' => $doc->id])->assertOk();
    }

    /** E2：未知类型的新建页（URL 手改 /documents/create/xxx）。 */
    public function test_E2_未知类型新建页不崩(): void
    {
        $this->get('/documents/create/not_a_real_type')
            ->assertStatus(404);
    }

    /** E2b：已禁用类型（return，enabled=false）的新建页应 404，URL 直达不能绕过业务开关。 */
    public function test_E2b_禁用类型新建页404(): void
    {
        $this->get('/documents/create/return')
            ->assertStatus(404);
    }

    /** E2c：启用类型新建入口（v5.11.0：生成空白草稿并 302 到编辑页，编辑页 200）。 */
    public function test_E2c_启用类型新建页全部200(): void
    {
        foreach (config('document_types.types', []) as $type => $def) {
            if (! ($def['enabled'] ?? false)) {
                continue;
            }
            $resp = $this->get(route('documents.create', $type));
            $doc = Document::where('type', $type)->latest('id')->first();
            $this->assertNotNull($doc, "{$type} 新建入口应生成空白草稿");
            $resp->assertRedirect(route('documents.edit', $doc->id));
            $this->get(route('documents.edit', $doc->id))->assertOk();
        }
    }

    /** E3：未知类型文档的打印页（print_view 兜底）。 */
    public function test_E3_未知类型文档打印页不崩(): void
    {
        $doc = Document::create([
            'type' => 'pds', 'doc_no' => 'PDS-EDGE-E3', 'title' => '说明书',
            'issued_date' => '2026-08-01', 'data' => [],
        ]);

        $this->get('/documents/' . $doc->id . '/print')->assertOk();
    }

    /** E4：台账——领料超库存 / 库存记录不存在。 */
    public function test_E4_台账领料边界不崩(): void
    {
        $inv = Inventory::create(['product_name' => '原料E4', 'qty' => 1, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->set('con_inventory_id', $inv->id)
            ->set('con_qty', '999')
            ->call('addConsumption')
            ->assertHasErrors('con_qty');

        Livewire::test(Ledger::class)
            ->set('con_inventory_id', 999999)
            ->set('con_qty', '1')
            ->call('addConsumption')
            ->assertHasErrors('con_inventory_id');
    }

    /** E5：订单状态机——非法状态值推进 / 退回。 */
    public function test_E5_非法状态推进退回不崩(): void
    {
        $order = Order::create([
            'order_no' => 'XS-EDGE-E5', 'type' => Order::TYPE_SALE, 'status' => 'ghost_status',
            'order_date' => '2026-08-01', 'total_amount' => '10.00',
        ]);

        Livewire::test(Orders::class)
            ->call('advance', $order->id)
            ->call('revoke', $order->id)
            ->assertOk();

        $order->refresh();
        $this->assertSame('ghost_status', $order->status, '非法状态不应被静默改写');
    }

    /** E6：无客户（供应商模式）的采购订单结款入账 + 退回冲账。 */
    public function test_E6_无客户采购订单结款冲账不崩(): void
    {
        $order = Order::create([
            'order_no' => 'CG-EDGE-E6', 'type' => Order::TYPE_PURCHASE, 'status' => Order::STATUS_RECONCILED,
            'order_date' => '2026-08-01', 'total_amount' => '50.00',
        ]);
        $order->items()->create(['product_name' => '原料E6', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50']);

        $c = Livewire::test(Orders::class);
        $c->call('advance', $order->id);
        $this->assertSame(5.0, (float) Inventory::where('product_name', '原料E6')->value('qty'));

        $c->call('revoke', $order->id);
        $this->assertSame(0.0, (float) Inventory::where('product_name', '原料E6')->value('qty'));
    }

    /** E7：完全没有公司设置记录时，设置页渲染与保存。 */
    public function test_E7_无公司设置时设置页可渲染并保存(): void
    {
        Livewire::test(Settings::class)
            ->assertOk()
            ->set('company_name', '示例制造有限公司')
            ->call('save');

        $this->assertDatabaseHas('company_settings', ['company_name' => '示例制造有限公司']);
    }

    /** E8：财务报表——反向区间 / 空区间 / 非法月份 / 切换模式。 */
    public function test_E8_财务报表区间边界不崩(): void
    {
        Livewire::test(FinancialReport::class)
            ->set('rangeMode', 'custom')
            ->set('from', '2026-12-31')
            ->set('to', '2026-01-01')
            ->call('applyCustom')
            ->assertSet('from', '2026-01-01')
            ->assertSet('to', '2026-12-31')
            ->set('yearMonth', '2026-13')
            ->call('applyMonth')
            ->assertHasErrors('yearMonth')
            ->set('rangeMode', 'month')
            ->assertOk();
    }

    /** E9：清空签发日期后保存单据（'' 会被写进 date 字段）。 */
    public function test_E9_清空签发日期保存不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'delivery'])
            ->set('issuedDate', '')
            ->set('validUntil', '')
            ->call('save');

        $this->assertSame(1, Document::where('type', 'delivery')->count());
    }

    /** E10：选产品带出——索引越界 / 产品不存在 / 该类型无 items 表。 */
    public function test_E10_选产品带出边界不崩(): void
    {
        $p = Product::create(['name' => '产品E10', 'code' => 'P-E10', 'spec' => '25L', 'unit' => '桶', 'price' => '88']);

        // 订单表单：索引越界 + 不存在的产品 id
        Livewire::test(OrderForm::class)
            ->call('applyProduct', 99, $p->id)
            ->call('applyProduct', 0, 999999)
            ->call('applyProduct', 0, $p->id)
            ->assertSet('items.0.product_name', '产品E10');

        // SDS：data 里根本没有 items 键
        Livewire::test(DocumentForm::class, ['type' => 'msds'])
            ->call('applyProduct', 0, $p->id)
            ->assertOk();
    }

    /** E11：明细行索引越界的删除 / 未知表键的增行。 */
    public function test_E11_增删明细行越界不崩(): void
    {
        Livewire::test(OrderForm::class)
            ->call('removeItem', 99)
            ->call('removeItem', -1)
            ->assertOk();

        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->call('removeItem', 'items', 99)
            ->call('removeItem', 'not_exist_key', 0)
            ->call('addItem', 'not_exist_key')
            ->assertOk();
    }

    /** E12：已结款订单在表单里保存——应被拦截且不崩（redirect 需要合法 orderId）。 */
    public function test_E12_已结款订单表单保存被拦截不崩(): void
    {
        $order = Order::create([
            'order_no' => 'XS-EDGE-E12', 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_SETTLED,
            'order_date' => '2026-08-01', 'settle_date' => '2026-08-02', 'total_amount' => '10.00',
        ]);
        $order->items()->create(['product_name' => 'P', 'qty' => 1, 'unit' => '件', 'unit_price' => '10', 'subtotal' => '10']);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->set('remark', '偷偷改')
            ->call('save');

        $order->refresh();
        $this->assertNotSame('偷偷改', $order->remark, '已结款订单不应被表单改写');
    }

    /** E13：产品表单——不存在的产品 id 应 404，不应 500。 */
    public function test_E13_不存在产品编辑页返回404(): void
    {
        $this->get('/products/999999/edit')->assertNotFound();
        $this->get('/orders/999999/edit')->assertNotFound();
        $this->get('/documents/999999/edit')->assertNotFound();
    }

    // =====================================================================
    // F 组：增删明细行后再保存（整包同步回归，类比已知 bug）
    // =====================================================================

    /** F1：订单表单——加两行 → 删中间一行 → 整包同步 → 保存。 */
    public function test_F1_订单增删行后保存不崩(): void
    {
        $row = fn (string $n, string $q, string $p) => [
            'product_id' => '', 'product_name' => $n, 'spec' => '', 'qty' => $q,
            'unit' => '件', 'unit_price' => $p, 'subtotal' => '0.00', 'remark' => '',
        ];

        Livewire::test(OrderForm::class)
            ->call('addItem')
            ->call('addItem')
            ->set('items', [$row('行1', '1', '10'), $row('行2', '2', '20'), $row('行3', '3', '30')])
            ->call('removeItem', 1)
            ->set('items', [$row('行1', '1', '10'), $row('行3', '3', '30')])
            ->set('items.1.qty', '4')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('orders', ['order_no' => Order::first()->order_no, 'total_amount' => '130.00']);
        $this->assertSame(2, Order::first()->items()->count());
    }

    /** F2：编辑既有订单——删光所有明细行后保存。 */
    public function test_F2_编辑订单删光明细后保存不崩(): void
    {
        $order = Order::create([
            'order_no' => 'XS-EDGE-F2', 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-08-01', 'total_amount' => '30.00',
        ]);
        $order->items()->create(['product_name' => 'a', 'qty' => 1, 'unit' => '件', 'unit_price' => '10', 'subtotal' => '10']);
        $order->items()->create(['product_name' => 'b', 'qty' => 1, 'unit' => '件', 'unit_price' => '20', 'subtotal' => '20']);

        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('removeItem', 0)
            ->call('removeItem', 0)
            ->call('save')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame(0, $order->items()->count());
        $this->assertSame('0.00', (string) $order->total_amount);
    }

    /** F3：单据表单——各表键增删行后保存（说明书/SDS 有多个明细表）。 */
    public function test_F3_单据多表键增删行后保存不崩(): void
    {
        Livewire::test(DocumentForm::class, ['type' => 'manual'])
            ->call('addItem', 'conditions')
            ->call('addItem', 'startup_materials')
            ->call('addItem', 'packaging')
            ->call('removeItem', 'conditions', 0)
            ->set('data.conditions', [['project' => '温度', 'range' => '50', 'standard' => '±2']])
            ->call('save');

        $doc = Document::where('type', 'manual')->first();
        $this->assertNotNull($doc);
        $this->assertSame('温度', $doc->data['conditions'][0]['project'] ?? null);

        Livewire::test(DocumentForm::class, ['type' => 'msds'])
            ->call('addItem', 'components')
            ->call('addItem', 'physchem')
            ->call('addItem', 'msds_items')
            ->call('removeItem', 'components', 0)
            ->call('save');

        $this->assertSame(1, Document::where('type', 'msds')->count());
    }

    /** F4：送货单增删明细行 → 保存 → 生成订单（跨组件的整包同步链路）。 */
    public function test_F4_送货单增删行后生成订单不崩(): void
    {
        $c = Customer::create(['name' => 'F4 客户']);

        // 直接落库一个「已保存」的送货单，再经 mount(['id'=>...]) 注入真实 docId，
        // 随后整包同步增删明细行，最后由送货单生成订单。
        // 这样避免两点：① 未保存(docId=null)触发 D2 的 route() 崩溃；
        // ② save() 返回 redirect 后链式调用会重置组件状态、丢失 docId。
        $doc = Document::create([
            'type' => 'delivery', 'doc_no' => 'DEL-EDGE-F4', 'title' => 'F4 送货单',
            'issued_date' => '2026-08-01', 'customer_id' => $c->id, 'data' => [],
        ]);

        Livewire::test(DocumentForm::class, ['id' => $doc->id])
            ->call('addItem')
            ->set('data.items', [
                ['name' => '镀液F4', 'spec' => '25L', 'qty' => '2', 'unit' => '桶', 'remark' => ''],
                ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'remark' => ''],
            ])
            ->call('removeItem', 'items', 1)      // 整包同步删行
            ->call('generateOrderFromDelivery');  // 内部 persist 已改明细并生成订单

        $order = Order::first();
        $this->assertNotNull($order, '送货单应生成订单');
        $this->assertSame('镀液F4', $order->items->first()?->product_name);

        // 生成后的订单在订单表单里再次整包同步保存（回归锁：整包同步 key=null 不崩）
        Livewire::test(OrderForm::class, ['id' => $order->id])
            ->call('addItem')
            ->set('items', array_values($order->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'product_name' => $i->product_name, 'spec' => $i->spec,
                'qty' => (string) $i->qty, 'unit' => $i->unit, 'unit_price' => (string) $i->unit_price,
                'subtotal' => (string) $i->subtotal, 'remark' => $i->remark,
            ])->all()))
            ->call('save')
            ->assertHasNoErrors();
    }
}
