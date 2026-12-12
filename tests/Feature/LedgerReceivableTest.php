<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v1.5.0 R3：应收口径守卫归属迁到 FinancialReport（断言逐字保留），
 * 记账页不再渲染应收 DOM。
 */
class LedgerReceivableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 应收账款口径：仅「未结款」销售订单计入应收；
     * 已结款（已转收入）与采购订单都不应出现。
     */
    public function test_receivable_shows_only_unsettled_sale_orders(): void
    {
        $customer = Customer::create([
            'name' => '应收测试客户',
            'contact_name' => '王经理',
            'phone' => '13800000000',
            'address' => '测试地址',
        ]);

        // 已对账（未结款）→ 应计入应收
        Order::create([
            'order_no' => 'XS-T-RECONCILED',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => now()->subDays(5)->format('Y-m-d'),
            'reconcile_date' => now()->subDays(2)->format('Y-m-d'),
            'total_amount' => 8000,
            'currency' => '¥',
        ]);

        // 已结款 → 不应计入应收（已转为收入）
        Order::create([
            'order_no' => 'XS-T-SETTLED',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_SETTLED,
            'order_date' => now()->subDays(10)->format('Y-m-d'),
            'total_amount' => 5000,
            'currency' => '¥',
        ]);

        // 采购订单（即便未结款）也不应计入应收
        Order::create([
            'order_no' => 'CG-T-PURCHASE',
            'customer_id' => null,
            'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_RECONCILED,
            'order_date' => now()->subDays(3)->format('Y-m-d'),
            'total_amount' => 3000,
            'currency' => '¥',
        ]);

        Livewire::test(\App\Livewire\FinancialReport::class)
            ->assertOk()
            ->assertSee('应收账款（未结款）')
            ->assertSee('XS-T-RECONCILED')
            ->assertSee('8,000.00')
            ->assertDontSee('XS-T-SETTLED')
            ->assertDontSee('CG-T-PURCHASE');
    }
}
