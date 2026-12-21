<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Models\Customer;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 客户详情页「快捷开单」验收：5 种单据入口齐全、参数正确、点击后能正常开单。
 *
 * 纯 UI 增量：本测试只验证按钮与 documents.create 的衔接，不改动任何单据逻辑。
 */
class CustomerQuickCreateButtonsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 快捷按钮类型键 => 页面上的准确文案（与 document_types.php 注册表一致）。
     *
     * @return array<string, string>
     */
    private function quickButtons(): array
    {
        return [
            'quotation' => '＋ 新建报价单',
            'delivery'  => '＋ 新建送货单',
            'contract'  => '＋ 新建合同',
            'statement' => '＋ 新建对账单',
            'purchase'  => '＋ 新建采购订单',
        ];
    }

    /**
     * 客户详情页顶部应恰好有 5 个快捷开单按钮，href 分别带正确的 type 与 customer 参数，
     * 且新增的对账单、采购订单按钮沿用次按钮样式（边框白底 + 深色适配）。
     */
    public function test_客户详情页五个快捷开单按钮齐全且参数正确(): void
    {
        $customer = Customer::create([
            'name'  => '快捷开单客户',
            'code'  => 'QJK-001',
            'phone' => '13800000000',
        ]);

        $html = (string) $this->get(route('customers.show', $customer->id))
            ->assertOk()
            ->getContent();

        foreach ($this->quickButtons() as $type => $label) {
            $href = route('documents.create', ['type' => $type, 'customer' => $customer->id]);

            $this->assertSame(
                1,
                substr_count($html, 'href="' . $href . '"'),
                "客户详情页应恰好有一个指向 {$type} 且带 customer={$customer->id} 的快捷按钮"
            );
            $this->assertStringContainsString('>' . $label . '</a>', $html, "{$type} 按钮文案应为「{$label}」");
        }

        preg_match_all(
            '/href="[^\"]*\/documents\/create\/[a-z]+\?customer=' . $customer->id . '"/',
            $html,
            $matches
        );
        $this->assertCount(5, $matches[0], '客户详情页快捷开单入口应恰好为 5 个');

        // 新增两个按钮必须是「次按钮」样式，与送货单/合同一致：边框白底、深色模式适配。
        foreach (['statement', 'purchase'] as $type) {
            $href = route('documents.create', ['type' => $type, 'customer' => $customer->id]);
            $this->assertMatchesRegularExpression(
                '#<a href="' . preg_quote($href, '#') . '"\s+class="magnetic rounded-xl border border-slate-300 bg-white[^"]*dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200"#',
                $html,
                "{$type} 快捷按钮应沿用次按钮样式"
            );
        }

        // 未启用的单据类型不得混入快捷区。
        $this->assertStringNotContainsString('documents/create/return', $html);
        $this->assertStringNotContainsString('documents/create/manual', $html);
    }

    /**
     * 点击对账单/采购订单按钮的目标 URL 能正常打开新建页；
     * 对账单带出客户抬头，采购订单按所点击客户带出供应商四字段（v2.5.0）。
     */
    public function test_对账单与采购订单按钮目标页可打开且带出客户(): void
    {
        $customer = Customer::create([
            'name'             => '抬头带出客户',
            'address'          => '深圳市南山区科技园',
            'shipping_address' => '东莞市长安镇工业区',
            'contact_name'     => '李四',
            'phone'            => '13900000000',
        ]);

        // v5.11.0：按钮 href 直达「流程页」——新建入口直接生成空白草稿并 302 到编辑页；5 种类型带 customer 都应可打开。
        foreach (array_keys($this->quickButtons()) as $type) {
            $before = Document::where('type', $type)->count();

            $response = $this->get(route('documents.create', ['type' => $type, 'customer' => $customer->id]));

            $doc = Document::where('type', $type)->latest('id')->firstOrFail();
            $this->assertSame($before + 1, Document::where('type', $type)->count(), "{$type} 新建入口应生成一张空白草稿");
            $response->assertRedirect(route('documents.edit', $doc->id));

            $this->get(route('documents.edit', $doc->id))
                ->assertOk()
                ->assertSee('页眉联系信息显示项');
        }

        // 对账单：客户抬头/地址/联系人/电话自动带出（现有 DocumentForm 映射，本次未改逻辑）。
        Livewire::withQueryParams(['customer' => $customer->id])
            ->test(DocumentForm::class, ['type' => 'statement'])
            ->assertOk()
            ->assertSet('selectedCustomerId', (string) $customer->id)
            ->assertSet('data.customer_name', $customer->name)
            ->assertSet('data.customer_address', $customer->shipping_address)
            ->assertSet('data.customer_contact', $customer->contact_name)
            ->assertSet('data.customer_phone', $customer->phone);

        // 采购订单：customer 参数被接收（保存时据此关联客户），
        // 且按用户业务口径把所点击客户预填为供应商名称/联系人/电话/注册地址。
        Livewire::withQueryParams(['customer' => $customer->id])
            ->test(DocumentForm::class, ['type' => 'purchase'])
            ->assertOk()
            ->assertSet('selectedCustomerId', (string) $customer->id)
            ->assertSet('data.supplier_name', $customer->name)
            ->assertSet('data.supplier_contact', $customer->contact_name)
            ->assertSet('data.supplier_phone', $customer->phone)
            ->assertSet('data.supplier_address', $customer->address);
    }

    /**
     * 原有 3 个按钮仍然可见，客户基础信息（联系人/电话/地址）未被快捷区改动影响。
     */
    public function test_原有客户详情内容无回归(): void
    {
        $customer = Customer::create([
            'name'         => '回归验证客户',
            'code'         => 'HG-001',
            'contact_name' => '王五',
            'phone'        => '13700000000',
            'address'      => '广州市天河区',
        ]);

        $this->get(route('customers.show', $customer->id))
            ->assertOk()
            ->assertSee('回归验证客户')
            ->assertSee('编号 HG-001')
            ->assertSee('王五')
            ->assertSee('13700000000')
            ->assertSee('广州市天河区')
            ->assertSee('＋ 新建报价单')
            ->assertSee('＋ 新建送货单')
            ->assertSee('＋ 新建合同');
    }
}
