<?php

namespace Tests\Feature;

use App\Livewire\FinancialReport;
use App\Livewire\Orders;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.5.0：全系统操作按钮统一胶囊样式（浅底细边 + 功能分色）；全系统日期字段不再带 00:00:00。
 */
class SystemActionPillAndDateFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_全系统操作按钮统一使用胶囊样式(): void
    {
        $views = [
            'components/file-preview-links.blade.php',
            'livewire/documents/index.blade.php',
            'livewire/customers/index.blade.php',
            'livewire/customers/show.blade.php',
            'livewire/products/index.blade.php',
            'livewire/products/show.blade.php',
            'livewire/ledger/index.blade.php',
            'livewire/orders/index.blade.php',
            'livewire/users/index.blade.php',
            'livewire/files/index.blade.php',
            'livewire/settings.blade.php',
            'livewire/backups/index.blade.php',
        ];
        foreach ($views as $view) {
            $source = (string) file_get_contents(resource_path('views/' . $view));
            $this->assertStringContainsString('act-pill', $source, $view . ' 应使用统一操作胶囊样式');
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach (['.act-pill', '.act-pill-icon', '.act-pill-brand', '.act-pill-neutral', '.act-pill-danger', '.act-pill-success'] as $needle) {
            $this->assertStringContainsString($needle, $css, 'app.css 缺少胶囊样式：' . $needle);
        }

        // v5.5.1：短文字/图标时也保持椭圆形（最小宽度 > 高度），不退化成圆形
        $this->assertStringContainsString('min-width: 4rem;', $css, '文本胶囊需最小宽度保持椭圆');
        $this->assertStringContainsString('width: 3.25rem;', $css, '图标胶囊需横向加宽保持椭圆');
        $this->assertStringContainsString('height: 2rem;', $css);

        // 产品列表/详情不再有下载入口（只留查看预览）
        $products = (string) file_get_contents(resource_path('views/livewire/products/index.blade.php'));
        $this->assertStringNotContainsString('download="{{ $file->file_name }}"', $products);
        $show = (string) file_get_contents(resource_path('views/livewire/products/show.blade.php'));
        $this->assertStringContainsString(':show-download="false"', $show, '产品详情附件只留查看');
    }

    public function test_全系统日期输出不再带00时00分00秒(): void
    {
        $date = now()->toDateString(); // 财报默认区间为本月，用今天日期确保命中
        $customer = Customer::create(['name' => '日期客户', 'phone' => '139']);
        SalesRecord::create(['record_date' => $date, 'amount' => '100']);
        PurchaseRecord::create([
            'record_date' => $date,
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租',
            'qty' => 1,
            'unit_price' => 0,
            'total' => '50',
        ]);
        Order::create([
            'order_no' => 'O-2026-0001',
            'customer_id' => $customer->id,
            'type' => 'sale',
            'status' => 'draft',
            'order_date' => $date,
            'total_amount' => '100',
        ]);

        foreach ([
            Livewire::test(FinancialReport::class)->html(),
            Livewire::test(Orders::class)->html(),
        ] as $html) {
            $html = (string) $html;
            $this->assertStringNotContainsString($date . ' 00:00:00', $html, '日期不得带 00:00:00');
            $this->assertStringContainsString($date, $html);
        }

        // 打印财报与客户详情/邮件视图的源码契约：日期字段一律 format('Y-m-d')
        $mustBeFormatted = [
            'print/financial-report.blade.php' => ['$s->record_date', '$e->record_date', '$c->record_date'],
            'livewire/financial-report.blade.php' => ['$s->record_date', '$e->record_date', '$c->record_date'],
            'livewire/customers/show.blade.php' => ['$doc->issued_date', '$o->order_date', '$s->record_date'],
            'livewire/orders/index.blade.php' => ['$o->order_date'],
            'livewire/email-document.blade.php' => ['$document->issued_date'],
        ];
        foreach ($mustBeFormatted as $view => $fields) {
            $source = (string) file_get_contents(resource_path('views/' . $view));
            foreach ($fields as $field) {
                $this->assertStringContainsString($field . "?->format('Y-m-d')", $source, $view . ' 缺少格式化：' . $field);
            }
        }
    }
}
