<?php

namespace Tests\Feature;

use App\Livewire\Customers;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDeleteGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_有订单的客户不可删除(): void
    {
        $customer = Customer::create(['name' => '有订单客户']);
        Order::create([
            'order_no' => 'XS-2026-9301',
            'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT,
            'order_date' => '2026-08-01',
            'total_amount' => '100.00',
        ]);

        (new Customers())->delete($customer->id);

        $this->assertNotNull(Customer::find($customer->id), '有订单的客户删除应被拦截，档案保留');
    }

    public function test_有单据的客户不可删除(): void
    {
        $customer = Customer::create(['name' => '有单据客户']);
        Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-2026-9301',
            'title' => '报价单',
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-01',
            'data' => [],
        ]);

        (new Customers())->delete($customer->id);

        $this->assertNotNull(Customer::find($customer->id), '有单据的客户删除应被拦截，档案保留');
    }

    public function test_无任何业务记录的客户可删除(): void
    {
        $customer = Customer::create(['name' => '空白客户']);

        (new Customers())->delete($customer->id);

        $this->assertNull(Customer::find($customer->id), '无订单无单据的客户应可正常删除');
    }
}
