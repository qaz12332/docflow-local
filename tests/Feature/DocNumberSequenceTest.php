<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\OrderForm;
use App\Models\CustomerFile;
use App\Models\Document;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

use function PHPUnit\Framework\assertEquals;
use function PHPUnit\Framework\assertNotEquals;

class DocNumberSequenceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 单号生成器应取「当年同类已用的最大序号 +1」，而非 count()+1。
     * 真正的隐患：删除「中间」记录后 count()+1 会高估可用数、与某个现存单号撞车（重复单号）；
     * max+1 永远取现存最大序号之后，保证不与任何现存单号冲突。
     */
    public function test_删除中间单据后新单号不与现存单据冲突(): void
    {
        foreach (['0001', '0002', '0003', '0004'] as $s) {
            Document::create(['type' => 'quotation', 'doc_no' => "Q-2026-$s", 'title' => "报价$s", 'data' => []]);
        }
        // 删除中间的 0002
        Document::where('doc_no', 'Q-2026-0002')->first()->delete();

        $form = new DocumentForm();
        $form->type = 'quotation';
        $no = (new \ReflectionMethod(DocumentForm::class, 'generateDocNo'))->invoke($form);

        // 旧写法 count()+1 会算出 0004，与现存 0004 撞车；新写法应为 0005
        assertEquals('Q-2026-0005', $no);
        assertEquals(0, Document::where('doc_no', $no)->count(), '新单号不应与现存单据冲突');
    }

    public function test_删除中间订单后新订单号不与现存订单冲突(): void
    {
        foreach (['0001', '0002', '0003', '0004'] as $s) {
            Order::create(['order_no' => "XS-2026-$s", 'type' => 'sale', 'status' => 'draft']);
        }
        Order::where('order_no', 'XS-2026-0002')->first()->delete();

        $form = new OrderForm();
        $form->type = 'sale';
        $no = (new \ReflectionMethod(OrderForm::class, 'generateOrderNo'))->invoke($form);

        assertEquals('XS-2026-0005', $no);
        assertEquals(0, Order::where('order_no', $no)->count());
    }

    public function test_空表时单号从0001开始(): void
    {
        $form = new DocumentForm();
        $form->type = 'quotation';
        $no = (new \ReflectionMethod(DocumentForm::class, 'generateDocNo'))->invoke($form);
        assertEquals('Q-2026-0001', $no);
    }

    /**
     * 公司级资料（customer_id 为 null）在文件列表里应安全显示「—」。
     * 回归守卫：防止退回不安全的 `$file->customer->name`（PHP 8 下读取 null 属性会报警告/报错）。
     */
    public function test_公司级文件空客户安全渲染(): void
    {
        $file = CustomerFile::create([
            'file_name'   => '收款资料.pdf',
            'file_path'   => 'customer-files/shoukuan.pdf',
            'file_type'   => 'invoice_info',
            'file_size'   => 100,
            'customer_id' => null,
        ]);

        // 1) 视图文件必须使用空安全写法
        $view = file_get_contents(resource_path('views/livewire/files/index.blade.php'));
        assertNotEquals(false, strpos($view, '$file->customer?->name'), '文件列表视图应使用 $file->customer?->name 空安全访问');

        // 2) 该表达式对空客户文件渲染不抛错、显示「—」
        $html = Blade::render('{{ $file->customer?->name ?? "—" }}', ['file' => $file]);
        assertEquals('—', trim($html));
    }
}
