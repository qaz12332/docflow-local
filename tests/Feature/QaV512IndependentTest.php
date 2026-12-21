<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\Ledger;
use App\Livewire\Mobile\Home;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立验收（严过关）——v5.12.0：
 *  H1 支出编辑弹层「入库」勾选、H2 affects_inventory 作为唯一依据、H3 保存并打印移除 + 规范。
 */
class QaV512IndependentTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(string $name): Customer
    {
        return Customer::create([
            'name' => $name,
            'address' => '惠州地址',
            'shipping_address' => '发货地址',
            'contact_name' => '吴先生',
            'phone' => '13800000000',
        ]);
    }

    // =====================================================================
    // H1 —— 支出编辑弹层「入库」勾选
    // =====================================================================

    /** H1-a：编辑弹层显示入库勾选框（桌面渲染 + 手机复用同一 Blade 的源码断言）。 */
    public function test_h1_编辑弹层显示入库勾选框_桌面与手机(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 1, 'unit' => 'kg', 'unit_price' => 2, 'total' => 2, 'affects_inventory' => true,
        ]);

        // 桌面：打开弹层后渲染出勾选框
        $html = Livewire::test(Ledger::class)->call('openEditExpense', $rec->id)->html();
        $this->assertStringContainsString('wire:model.live="edit_exp_inventory"', $html);
        $this->assertStringContainsString('入库（勾选后自动增加库存；取消后从库存扣除）', $html);

        // 手机：/m/ledger 复用同一个 Ledger 组件（源码断言 + 页面能渲染组件）
        $ledgerBlade = (string) file_get_contents(resource_path('views/livewire/ledger/index.blade.php'));
        $this->assertStringContainsString('wire:model.live="edit_exp_inventory"', $ledgerBlade);
        $mobileBlade = (string) file_get_contents(resource_path('views/mobile/ledger.blade.php'));
        $this->assertStringContainsString('<livewire:ledger />', $mobileBlade);
        $this->get(route('mobile.ledger'))->assertOk()->assertSee('wire:snapshot', false);
    }

    /** H1-b：打开弹层按当前记录 flag 回填（raw=true、非 raw false、非 raw 已入库 true、raw 但 false）。 */
    public function test_h1_打开弹层按当前flag回填(): void
    {
        $base = [
            'record_date' => now()->toDateString(), 'qty' => 1, 'unit' => 'kg',
            'unit_price' => 0, 'total' => 10,
        ];

        $rawTrue = PurchaseRecord::create($base + ['category' => 'raw_material', 'product_name' => '原料甲', 'affects_inventory' => true]);
        Livewire::test(Ledger::class)->call('openEditExpense', $rawTrue->id)->assertSet('edit_exp_inventory', true);

        $plainFalse = PurchaseRecord::create($base + ['category' => 'rent', 'product_name' => '房租', 'affects_inventory' => false]);
        Livewire::test(Ledger::class)->call('openEditExpense', $plainFalse->id)->assertSet('edit_exp_inventory', false);

        $plainTrue = PurchaseRecord::create($base + ['category' => 'package', 'product_name' => '包装', 'affects_inventory' => true]);
        Livewire::test(Ledger::class)->call('openEditExpense', $plainTrue->id)->assertSet('edit_exp_inventory', true);

        // v5.12.0：原材料也可处于「未入库」状态
        $rawFalse = PurchaseRecord::create($base + ['category' => 'raw_material', 'product_name' => '原料乙', 'affects_inventory' => false]);
        Livewire::test(Ledger::class)->call('openEditExpense', $rawFalse->id)->assertSet('edit_exp_inventory', false);
    }

    /** H1-c：raw 取消勾选后保存 → flag=false、库存回滚并清理空行、scope 不查出、进出存/首页不显示、删除不二次回滚。 */
    public function test_h1_原材料取消勾选后保存全链路生效(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->assertSet('edit_exp_inventory', true)
            ->set('edit_exp_inventory', false)
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('raw_material', $rec->category, '类别不变');
        $this->assertSame(0, (int) $rec->affects_inventory, 'flag 应变为 false');

        // 旧库存 5-5=0 且无其它引用 → 清理
        $this->assertNull(Inventory::where('product_name', '硫酸')->first());

        // scope 不再查出
        $this->assertFalse(
            PurchaseRecord::query()->inventoryAffecting()->whereKey($rec->id)->exists(),
            '取消入库后不应被 inventoryAffecting 查出'
        );

        // Ledger.stockRows 与手机首页库存速览都不再显示该品名
        $rows = collect(Livewire::test(Ledger::class)->instance()->stockRows());
        $this->assertNull($rows->firstWhere('key', '硫酸'));
        $homeNames = collect(Livewire::test(Home::class)->viewData('stockList'))->pluck('name')->all();
        $this->assertNotContains('硫酸', $homeNames);

        // 删除不再二次回滚（不崩、库存仍空）
        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);
        $this->assertSame(0, Inventory::where('product_name', '硫酸')->count());
    }

    /** H1-d：非 raw 勾选后加库存、再取消后回滚。 */
    public function test_h1_非原材料勾选与取消入库(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'daily', 'product_name' => '日用品',
            'qty' => 2, 'unit' => '个', 'unit_price' => 0, 'total' => 20, 'affects_inventory' => false,
        ]);

        // 勾选 → 加库存
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_inventory', true)
            ->call('saveEditExpense')
            ->assertHasNoErrors();
        $this->assertSame(1, (int) $rec->fresh()->affects_inventory);
        $this->assertEquals(2, (float) Inventory::where('product_name', '日用品')->firstOrFail()->qty);

        // 再取消 → 回滚并清理
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_inventory', false)
            ->call('saveEditExpense')
            ->assertHasNoErrors();
        $this->assertSame(0, (int) $rec->fresh()->affects_inventory);
        $this->assertNull(Inventory::where('product_name', '日用品')->first());
    }

    /** H1-e：保持勾选改数量 / 换品名 → 库存差额正确。 */
    public function test_h1_保持勾选改数量与换品名库存差额正确(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 4, 'unit' => 'kg', 'unit_price' => 5, 'total' => 20, 'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '6')
            ->set('edit_exp_product', '盐酸')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertSame(1, (int) $rec->fresh()->affects_inventory, '保持勾选');
        $old = Inventory::where('product_name', '硫酸')->first();
        $this->assertNotNull($old, '旧库存仍 >0 不删');
        $this->assertEquals(6, (float) $old->qty, '10 - 4 = 6');
        $this->assertEquals(6, (float) Inventory::where('product_name', '盐酸')->firstOrFail()->qty, '新品名 +6');
    }

    /** H1-f：切换类别重置勾选（raw→rent=false，可手改回 true；切回 raw=true）。 */
    public function test_h1_切换类别重置勾选且可手改(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 1, 'unit' => 'kg', 'unit_price' => 2, 'total' => 2, 'affects_inventory' => true,
        ]);

        $c = Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->assertSet('edit_exp_inventory', true)
            ->set('edit_exp_category', 'rent')
            ->assertSet('edit_exp_inventory', false, '切到非 raw 默认不入库')
            ->set('edit_exp_inventory', true)   // 用户手改回勾选
            ->assertSet('edit_exp_inventory', true)
            ->set('edit_exp_category', 'raw_material')
            ->assertSet('edit_exp_inventory', true, '切回 raw 默认入库');

        // 关闭后重置
        $c->call('closeEditExpenseModal')
            ->assertSet('showEditExpenseModal', false)
            ->assertSet('edit_exp_inventory', false);
        $this->assertSame('raw_material', $rec->fresh()->category, '未保存不应改数据');
    }

    /** H1-g：原校验不变（raw 负数量、空品名、非法类别、非 raw 负金额报错；0 元仍允许）。 */
    public function test_h1_原校验仍生效且0元仍允许(): void
    {
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 2, 'unit' => 'kg', 'unit_price' => 2, 'total' => 4, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_qty', '-1')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_qty');

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_product', '')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_product');

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_category', 'utilities') // raw 记录可选 8 类，但旧 code 仍非法
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_category');

        $plain = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'daily', 'product_name' => '日用品',
            'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => 10, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $plain->id)
            ->set('edit_exp_amount', '-5')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_amount');

        // 0 元仍允许（v5.2 口径）
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $plain->id)
            ->set('edit_exp_amount', '0')
            ->call('saveEditExpense')
            ->assertHasNoErrors();
        $this->assertEquals(0, (float) $plain->fresh()->total);
    }

    /** H1-h：raw 且 flag=false 的编辑/删除不碰无关库存。 */
    public function test_h1_raw且未入库的编辑与删除不碰无关库存(): void
    {
        // 无关库存（由别的入库记录产生）
        Inventory::create(['product_name' => '硫酸', 'qty' => 7, 'unit' => 'kg']);
        $rawFalse = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rawFalse->id)
            ->set('edit_exp_amount', '99')
            ->call('saveEditExpense')
            ->assertHasNoErrors();
        $this->assertEquals(7, (float) Inventory::where('product_name', '硫酸')->first()->qty, '编辑不应扣无关库存');

        Livewire::test(Ledger::class)->call('deleteExpense', $rawFalse->id);
        $this->assertNull($rawFalse->fresh());
        $this->assertEquals(7, (float) Inventory::where('product_name', '硫酸')->first()->qty, '删除不应扣无关库存');
    }

    // =====================================================================
    // H2 —— affects_inventory 作为唯一依据
    // =====================================================================

    /** H2-a：生产写入路径（addExpense raw / 非 raw 勾选 / 非 raw 不勾 / Order::postToLedger）flag 正确。 */
    public function test_h2_生产写入路径flag正确(): void
    {
        $customer = $this->makeCustomer('写入客户');

        // ① addExpense raw 分支 → true
        Livewire::test(Ledger::class)
            ->set('exp_category', 'raw_material')
            ->set('exp_product', '原料R')
            ->set('exp_qty', '2')
            ->set('exp_price', '3')
            ->call('addExpense')
            ->assertHasNoErrors();
        $this->assertSame(1, (int) PurchaseRecord::where('product_name', '原料R')->firstOrFail()->affects_inventory);

        // ② 非 raw + willInventory（常用项目勾入库）→ true
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->set('qiName', '包装项目')
            ->set('qiCategory', 'package')
            ->set('qiInventory', true)
            ->call('saveQuickItem')
            ->assertHasNoErrors();
        $item = \App\Models\QuickExpenseItem::where('name', '包装项目')->firstOrFail();

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '3')
            ->set('exp_amount', '30')
            ->call('submitExpense')
            ->assertHasNoErrors();
        $this->assertSame(1, (int) PurchaseRecord::where('product_name', '包装项目')->firstOrFail()->affects_inventory);

        // ③ 非 raw 未勾 → false
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_inventory', false)
            ->set('exp_qty', '1')
            ->set('exp_amount', '10')
            ->call('submitExpense')
            ->assertHasNoErrors();
        $nonInv = PurchaseRecord::where('product_name', '包装项目')->orderByDesc('id')->firstOrFail();
        $this->assertSame(0, (int) $nonInv->affects_inventory);

        // ④ Order::postToLedger 采购单入账 → true
        $order = Order::create([
            'order_no' => 'CG-512-0001', 'customer_id' => $customer->id,
            'type' => Order::TYPE_PURCHASE, 'status' => Order::STATUS_SETTLED,
            'order_date' => now()->toDateString(), 'total_amount' => '50.00',
        ]);
        $order->items()->create([
            'product_name' => '原料P', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50',
        ]);
        $order->postToLedger();
        $this->assertSame(1, (int) PurchaseRecord::where('product_name', '原料P')->firstOrFail()->affects_inventory);
    }

    /** H2-b：迁移回填历史 raw 记录 flag=true（且可重复执行）。 */
    public function test_h2_迁移回填历史原材料flag_true(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '历史原料',
            'qty' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total' => 1, 'affects_inventory' => false,
        ]);

        $migration = require database_path('migrations/2026_12_20_000001_add_affects_inventory_to_purchase_records.php');
        $migration->up();
        $this->assertSame(1, (int) $rec->fresh()->affects_inventory);

        $migration->up();
        $this->assertSame(1, (int) $rec->fresh()->affects_inventory, '幂等');
    }

    /** H2-c：scope 只查 flag（raw 且 false 不查、非 raw 且 true 查）；category 展示/导出口径不受影响。 */
    public function test_h2_scope只查flag且类别口径不受影响(): void
    {
        $base = ['record_date' => now()->toDateString(), 'qty' => 1, 'unit' => 'kg', 'unit_price' => 0, 'total' => 1];
        $rawFalse = PurchaseRecord::create($base + ['category' => 'raw_material', 'product_name' => '原料未入库', 'affects_inventory' => false]);
        $rawTrue = PurchaseRecord::create($base + ['category' => 'raw_material', 'product_name' => '原料已入库', 'affects_inventory' => true]);
        $plainTrue = PurchaseRecord::create($base + ['category' => 'package', 'product_name' => '包装已入库', 'affects_inventory' => true]);
        $plainFalse = PurchaseRecord::create($base + ['category' => 'rent', 'product_name' => '房租未入库', 'affects_inventory' => false]);

        $names = PurchaseRecord::query()->inventoryAffecting()->pluck('product_name')->all();
        sort($names);
        $this->assertSame(['包装已入库', '原料已入库'], $names, 'scope 只认 flag，不看 category');

        // category 展示与导出不受 flag 影响
        $this->assertSame('原材料化学品', $rawFalse->categoryLabel());

        $c = Livewire::test(Ledger::class)->set('filterCategory', 'raw_material');
        $csv = (function () use ($c) {
            ob_start();
            $c->instance()->exportExpenseCsv()->sendContent();

            return (string) ob_get_clean();
        })();
        $this->assertStringContainsString('原料未入库', $csv, '导出按 category，raw 且 false 仍应在内');
        $this->assertStringNotContainsString('包装已入库', $csv);
    }

    /** H2-d：deleteExpense 对 raw 且 flag=false 不回滚库存。 */
    public function test_h2_deleteExpense对raw且false不回滚(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 9, 'unit' => 'kg']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => 'raw_material', 'product_name' => '硫酸',
            'qty' => 4, 'unit' => 'kg', 'unit_price' => 2, 'total' => 8, 'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertNull($rec->fresh());
        $this->assertEquals(9, (float) Inventory::where('product_name', '硫酸')->first()->qty);
    }

    // =====================================================================
    // H3 —— 保存并打印移除 / 版本 / 规范
    // =====================================================================

    /** H3-a：saveAndPrint 方法与按钮均已移除；save() 仍留本单并 flash doc_no。 */
    public function test_h3_保存并打印已移除且save仍留本单(): void
    {
        $php = (string) file_get_contents(app_path('Livewire/DocumentForm.php'));
        $blade = (string) file_get_contents(resource_path('views/livewire/documents/form.blade.php'));

        $this->assertStringNotContainsString('function saveAndPrint', $php);
        $this->assertStringNotContainsString('wire:click="saveAndPrint"', $blade);
        // Blade 注释里提及旧按钮名不算残留；真正渲染出的页面不得有该按钮
        $doc = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-512-0002', 'title' => '报价单',
            'issued_date' => now()->toDateString(), 'data' => ['items' => []],
        ]);
        $this->assertStringNotContainsString('保存并打印', Livewire::test(DocumentForm::class, ['id' => $doc->id])->html());

        // 全仓 app/resources 无残留
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($it as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                $this->assertStringNotContainsString('saveAndPrint', (string) file_get_contents($f->getPathname()));
            }
        }
        $it2 = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($it2 as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.blade.php')) {
                $this->assertStringNotContainsString('saveAndPrint', (string) file_get_contents($f->getPathname()));
            }
        }

        $comp = Livewire::test(DocumentForm::class, ['type' => 'delivery'])->call('save');
        $doc = Document::where('type', 'delivery')->latest('id')->firstOrFail();
        $comp->assertRedirect(route('documents.edit', $doc->id));
        $this->assertStringContainsString('已保存：' . $doc->doc_no, (string) session('notify'));
        $this->assertStringNotContainsString('打印 / 导出 PDF', (string) session('notify'));
    }

    /** H3-b：仍保留「保存」+「打印 / 导出 PDF」target=_blank 链接（href=documents.print，仅已保存单据）。 */
    public function test_h3_保存与新窗口打印链接仍保留(): void
    {
        $src = (string) file_get_contents(resource_path('views/livewire/documents/form.blade.php'));
        $this->assertStringContainsString('wire:submit.prevent="save"', $src);
        $this->assertStringContainsString('打印 / 导出 PDF', $src);
        $this->assertStringContainsString('target="_blank"', $src);

        $customer = $this->makeCustomer('打印客户');
        $doc = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-512-0001', 'title' => '报价单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['customer_name' => $customer->name, 'items' => []],
        ]);

        $html = Livewire::test(DocumentForm::class, ['id' => $doc->id])->html();
        $this->assertMatchesRegularExpression(
            '/<a href="' . preg_quote(route('documents.print', $doc->id), '/') . '"[^>]*target="_blank"/',
            $html
        );
        $this->assertStringContainsString('打印 / 导出 PDF', $html);

        // 新建页不渲染打印链接
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])->assertDontSee('打印 / 导出 PDF');
    }

    /** H3-c：版本 5.12.0 / 2026-12-21、CHANGELOG 首条；视图规范无行内 @php(、表单控件无 text-xs/sm。 */
    public function test_h3_版本与视图规范(): void
    {
        $this->assertSame('5.12.0', (string) config('version.app'));
        $this->assertSame('2026-12-21', (string) config('version.released_at'));

        $changelog = (string) file_get_contents(base_path('VERSION-CHANGELOG.md'));
        $this->assertStringContainsString('- v5.12.0 (2026-12-21)', $changelog);
        $this->assertLessThan(
            strpos($changelog, '- v5.11.0 (2026-12-21)'),
            strpos($changelog, '- v5.12.0 (2026-12-21)')
        );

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
        $this->assertSame([], $unexpected, '不应新增行内 @php(');
        $this->assertSame([], $badControls, 'input/select/textarea 不应带 text-xs/sm');
    }
}
