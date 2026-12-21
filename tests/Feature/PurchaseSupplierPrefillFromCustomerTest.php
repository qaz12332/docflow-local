<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.5.0：客户页「＋ 新建采购订单」按所点击客户预填供应商字段。
 *
 * 红线：只验证 mount 阶段的四个 supplier_* 字段；采购单保存、账目、库存、
 * 其他单据类型与无参数入口均保持原有行为。
 */
class PurchaseSupplierPrefillFromCustomerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 客户四字段全部给非默认值，并让收货地址与注册地址不同，
     * 以便验证供应商地址取的是客户主数据 address 而非 shipping_address。
     */
    private function makeCustomer(): Customer
    {
        return Customer::create([
            'name'             => '示例供应商客户',
            'contact_name'     => '张三',
            'phone'            => '13812345678',
            'address'          => '深圳市南山区科技园 1 号',
            'shipping_address' => '东莞市长安镇收货仓',
        ]);
    }

    /**
     * 供应商字段键（按表单顺序）。
     *
     * @return array<int, string>
     */
    private function supplierKeys(): array
    {
        return ['supplier_name', 'supplier_contact', 'supplier_phone', 'supplier_address'];
    }

    /**
     * 客户字段 => 期望供应商字段值。
     *
     * @return array<string, string>
     */
    private function expectedSupplierValues(Customer $customer): array
    {
        return [
            'supplier_name'    => $customer->name,
            'supplier_contact' => $customer->contact_name,
            'supplier_phone'   => $customer->phone,
            'supplier_address' => $customer->address,
        ];
    }

    /** 从客户页带 customer 参数开采购单：四字段等于客户对应信息。 */
    public function test_带customer参数开采购单供应商四字段按客户预填(): void
    {
        $customer = $this->makeCustomer();

        $component = Livewire::withQueryParams(['customer' => $customer->id])
            ->test(DocumentForm::class, ['type' => 'purchase'])
            ->assertOk()
            ->assertSet('selectedCustomerId', (string) $customer->id);

        foreach ($this->expectedSupplierValues($customer) as $key => $value) {
            $component->assertSet('data.' . $key, $value);
        }

        // 端到端（v5.11.0：新建入口直接生成空白草稿并 302 到编辑页）：
        // 草稿数据中即已按客户预填供应商四字段，编辑页输入框也带出预填值。
        $response = $this->get(route('documents.create', ['type' => 'purchase', 'customer' => $customer->id]));
        $doc = Document::where('type', 'purchase')->latest('id')->firstOrFail();
        $response->assertRedirect(route('documents.edit', $doc->id));

        foreach ($this->expectedSupplierValues($customer) as $key => $value) {
            $this->assertSame($value, $doc->data[$key] ?? null, "空白草稿的 {$key} 应按客户预填");
        }

        $html = (string) $this->get(route('documents.edit', $doc->id))->assertOk()->getContent();
        foreach ($this->expectedSupplierValues($customer) as $value) {
            $this->assertStringContainsString('value="' . $value . '"', $html);
        }
    }

    /** 从文件生成页等其他入口新建采购单（无 customer 参数）：四字段保持空白。 */
    public function test_无customer参数新建采购单供应商四字段仍为空白(): void
    {
        $component = Livewire::test(DocumentForm::class, ['type' => 'purchase'])
            ->assertOk()
            ->assertSet('selectedCustomerId', '');

        foreach ($this->supplierKeys() as $key) {
            $component->assertSet('data.' . $key, '');
        }
    }

    /** customer 参数指向不存在的客户：不预填，也不报错。 */
    public function test_customer参数指向不存在客户时供应商字段保持空白(): void
    {
        $component = Livewire::withQueryParams(['customer' => 999999])
            ->test(DocumentForm::class, ['type' => 'purchase'])
            ->assertOk();

        foreach ($this->supplierKeys() as $key) {
            $component->assertSet('data.' . $key, '');
        }
    }

    /** 其他单据类型带 customer 参数时，不得被写入任何供应商字段。 */
    public function test_其他单据类型带customer参数不受供应商预填影响(): void
    {
        $customer = $this->makeCustomer();

        foreach (['quotation', 'delivery', 'contract', 'statement'] as $type) {
            $data = Livewire::withQueryParams(['customer' => $customer->id])
                ->test(DocumentForm::class, ['type' => $type])
                ->assertOk()
                ->get('data');

            foreach ($this->supplierKeys() as $key) {
                $this->assertArrayNotHasKey($key, $data, "{$type} 不应写入供应商字段 {$key}");
            }
        }
    }

    /**
     * 采购单保存链路无回归：预填值随单据落库且客户关联正确；
     * 仅保存采购单据不得触发入账或库存变动（postToLedger 仍只由订单结款驱动）。
     */
    public function test_采购单保存后供应商字段入库且账目库存无变动(): void
    {
        $customer = $this->makeCustomer();

        $component = Livewire::withQueryParams(['customer' => $customer->id])
            ->test(DocumentForm::class, ['type' => 'purchase'])
            ->assertOk()
            ->call('save');

        $doc = Document::where('type', 'purchase')->latest('id')->firstOrFail();
        // v5.10.0：保存后留在本单详情页（不再跳回列表）
        $component->assertRedirect(route('documents.edit', $doc->id));
        $this->assertSame($customer->id, $doc->customer_id);
        foreach ($this->expectedSupplierValues($customer) as $key => $value) {
            $this->assertSame($value, $doc->data[$key]);
        }

        $this->assertSame(0, PurchaseRecord::count());
        $this->assertSame(0, Inventory::count());
    }
}
