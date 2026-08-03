<?php

namespace Tests\Feature;

use App\Livewire\ActivityLogs;
use App\Livewire\CustomerForm;
use App\Livewire\Customers;
use App\Livewire\DocumentForm;
use App\Livewire\Documents;
use App\Livewire\Ledger;
use App\Livewire\Orders;
use App\Livewire\ProductForm;
use App\Livewire\Products;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseRecord;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T03 操作日志（U-04 / U-05）：各切点落日志、快照字段、筛选、分页、导出。
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_新建单据产生create日志且user_name快照正确(): void
    {
        $customer = Customer::create([
            'name' => '测试客户', 'address' => '东莞', 'contact_name' => '王', 'phone' => '13800000000',
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('selectedCustomerId', $customer->id)
            ->set('data.items.0', [
                'name' => '测试品', 'spec' => '', 'qty' => '1', 'unit' => '个', 'price' => '10', 'amount' => '',
            ])
            ->call('save');

        $doc = Document::where('type', 'quotation')->latest('id')->first();
        $this->assertNotNull($doc);

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_CREATE)
            ->where('subject_type', 'document')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($doc->id, $log->subject_id);
        $this->assertSame($doc->doc_no, $log->subject_label);
        $this->assertSame(auth()->user()->name, $log->user_name);
        $this->assertSame(auth()->id(), $log->user_id);
    }

    public function test_修改单据产生update日志(): void
    {
        $doc = Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-2026-8888',
            'title' => '报价 Q-2026-8888',
            'issued_date' => '2026-08-01',
            'data' => [
                'items' => [['name' => '旧品名', 'spec' => '', 'qty' => '1', 'unit' => '个', 'price' => '10', 'amount' => '10']],
            ],
        ]);

        Livewire::test(DocumentForm::class, ['type' => 'quotation', 'id' => $doc->id])
            ->set('data.items.0.name', '新品名')
            ->call('save');

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_UPDATE)
            ->where('subject_type', 'document')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($doc->id, $log->subject_id);
        $this->assertSame('Q-2026-8888', $log->subject_label);
    }

    public function test_删除单据产生delete日志且doc_no快照先取(): void
    {
        $doc = Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-2026-9999',
            'title' => '报价 Q-2026-9999',
            'data' => ['items' => []],
        ]);

        Livewire::test(Documents::class)->call('delete', $doc->id);

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_DELETE)
            ->where('subject_type', 'document')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($doc->id, $log->subject_id);
        $this->assertSame('Q-2026-9999', $log->subject_label);
        $this->assertSame(auth()->user()->name, $log->user_name);
    }

    public function test_新建客户与删除客户均埋点(): void
    {
        Livewire::test(CustomerForm::class)
            ->set('name', '待删客户')
            ->set('code', 'CUS-001')
            ->call('save');

        $customer = Customer::where('code', 'CUS-001')->first();
        $this->assertNotNull($customer);

        $createLog = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_CREATE)
            ->where('subject_type', 'customer')
            ->first();
        $this->assertNotNull($createLog);
        $this->assertSame('待删客户', $createLog->subject_label);

        Livewire::test(Customers::class)->call('delete', $customer->id);

        $deleteLog = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_DELETE)
            ->where('subject_type', 'customer')
            ->first();
        $this->assertNotNull($deleteLog);
        $this->assertSame('待删客户', $deleteLog->subject_label);
    }

    public function test_产品创建与删除均埋点(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '镀镍添加剂')
            ->set('code', 'P-001')
            ->set('price', '10')
            ->set('cost', '5')
            ->call('save');

        $product = Product::where('code', 'P-001')->first();
        $this->assertNotNull($product);

        $createLog = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_CREATE)
            ->where('subject_type', 'product')
            ->first();
        $this->assertNotNull($createLog);
        $this->assertSame('镀镍添加剂', $createLog->subject_label);

        Livewire::test(Products::class)->call('delete', $product->id);

        $deleteLog = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_DELETE)
            ->where('subject_type', 'product')
            ->first();
        $this->assertNotNull($deleteLog);
        $this->assertSame('镀镍添加剂', $deleteLog->subject_label);
    }

    public function test_推进订单状态产生update日志(): void
    {
        $order = Order::create([
            'order_no' => 'XS-2026-0001',
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT,
            'total_amount' => '100.00',
        ]);

        Livewire::test(Orders::class)->call('advance', $order->id);

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_UPDATE)
            ->where('subject_type', 'order')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame('XS-2026-0001', $log->subject_label);
        $this->assertStringContainsString('推进到', (string) $log->description);
    }

    public function test_删除支出记录产生delete日志(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => '2026-08-01',
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸镍',
            'qty' => 5,
            'unit_price' => 10,
            'total' => 50,
        ]);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_DELETE)
            ->where('subject_type', 'ledger')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame('硫酸镍', $log->subject_label);
    }

    public function test_导出客户CSV产生export日志(): void
    {
        Customer::create(['name' => '甲', 'address' => 'x', 'contact_name' => 'y', 'phone' => 'z']);

        $component = Livewire::test(Customers::class);
        $component->instance()->exportCsv();

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_EXPORT)
            ->where('subject_type', 'customer')
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('导出客户 CSV（1 条）', (string) $log->description);
    }

    public function test_日志页导出产生export日志(): void
    {
        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', auth()->id(), auth()->user()->name);

        $component = Livewire::test(ActivityLogs::class);
        $component->instance()->exportCsv();

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_EXPORT)
            ->where('subject_type', 'system')
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('导出操作日志 CSV（1 条）', (string) $log->description);
    }

    public function test_日志页可按操作者筛选(): void
    {
        $admin = auth()->user();
        $other = User::factory()->create(['name' => '李四']);

        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', $admin->id, $admin->name);

        Auth::login($other);
        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', $other->id, $other->name);
        Auth::login($admin);

        $filtered = ActivityLog::query()->filter(['user_id' => $other->id])->get();
        $this->assertCount(1, $filtered);
        $this->assertSame('李四', $filtered->first()->user_name);

        Livewire::test(ActivityLogs::class)
            ->set('filterUser', (string) $other->id)
            ->assertOk();
    }

    public function test_日志页可按动作与关键词筛选(): void
    {
        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', auth()->id(), auth()->user()->name);
        ActivityLogger::log(ActivityLog::ACTION_DELETE, 'document', 1, 'Q-2026-0001');

        $byAction = ActivityLog::query()->filter(['action' => ActivityLog::ACTION_DELETE])->get();
        $this->assertCount(1, $byAction);
        $this->assertSame(ActivityLog::ACTION_DELETE, $byAction->first()->action);

        $bySearch = ActivityLog::query()->filter(['search' => 'Q-2026-0001'])->get();
        $this->assertCount(1, $bySearch);
    }

    public function test_日志页可按日期范围筛选(): void
    {
        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', auth()->id(), auth()->user()->name);

        // 把这条日志改到两天前，验证日期筛选能把它排除
        $log = ActivityLog::first();
        $log->created_at = now()->subDays(2);
        $log->save();

        ActivityLogger::log(ActivityLog::ACTION_LOGOUT, 'user', auth()->id(), auth()->user()->name);

        $filtered = ActivityLog::query()->filter([
            'date_from' => now()->subDay()->format('Y-m-d'),
            'date_to' => now()->format('Y-m-d'),
        ])->get();

        $this->assertCount(1, $filtered);
        $this->assertSame(ActivityLog::ACTION_LOGOUT, $filtered->first()->action);
    }

    public function test_日志页分页每页30条(): void
    {
        for ($i = 0; $i < 35; $i++) {
            ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', auth()->id(), auth()->user()->name);
        }

        $component = Livewire::test(ActivityLogs::class)->assertOk();

        $logs = $component->viewData('logs');
        $this->assertSame(35, $logs->total());
        $this->assertCount(30, $logs);
    }

    public function test_用户删除后日志user_name快照保留(): void
    {
        $admin = auth()->user();
        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', $admin->id, $admin->name);
        $admin->delete();

        $log = ActivityLog::first();
        $this->assertNotNull($log);
        $this->assertNotNull($log->user_name, 'user_name 快照应保留');
        $this->assertNull($log->user_id, '用户删除后 user_id 应置空（nullOnDelete）');
    }
}
