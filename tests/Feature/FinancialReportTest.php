<?php

namespace Tests\Feature;

use App\Models\ConsumptionRecord;
use App\Models\Customer;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinancialReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_财务报表按区间汇总收入支出与利润(): void
    {
        $date = now()->format('Y-m-d');
        $cust = Customer::create(['name' => '报表客户']);

        SalesRecord::create(['record_date' => $date, 'customer_id' => $cust->id, 'amount' => '1000.00', 'remark' => '']);
        PurchaseRecord::create(['record_date' => $date, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL, 'product_name' => '原料A', 'qty' => 10, 'unit' => 'kg', 'unit_price' => '40', 'total' => '400.00']);
        PurchaseRecord::create(['record_date' => $date, 'category' => PurchaseRecord::CATEGORY_RENT, 'product_name' => '房租', 'qty' => 0, 'unit' => null, 'unit_price' => 0, 'total' => '200.00']);
        ConsumptionRecord::create(['record_date' => $date, 'product_name' => '原料A', 'qty' => '3', 'unit' => 'kg']);

        Livewire::test(\App\Livewire\FinancialReport::class)
            ->assertSee('¥1,000.00')   // 收入
            ->assertSee('¥600.00')      // 支出 400 + 200
            ->assertSee('¥400.00');     // 利润 1000 - 600
    }

    public function test_生产消耗只扣库存不计入利润(): void
    {
        $date = now()->format('Y-m-d');
        SalesRecord::create(['record_date' => $date, 'amount' => '500.00']);
        PurchaseRecord::create(['record_date' => $date, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL, 'product_name' => 'P', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'total' => '50.00']);
        ConsumptionRecord::create(['record_date' => $date, 'product_name' => 'P', 'qty' => '100', 'unit' => 'kg']); // 大量消耗不影响利润

        Livewire::test(\App\Livewire\FinancialReport::class)
            ->assertSee('¥500.00')   // 收入
            ->assertSee('¥50.00')    // 支出（仅采购）
            ->assertSee('¥450.00');  // 利润 500 - 50
    }
}
