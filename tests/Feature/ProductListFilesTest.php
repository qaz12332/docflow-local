<?php

namespace Tests\Feature;

use App\Livewire\Products;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.3.0：产品库列表页「资料」列改为纯类型小标签，文件名只进 title 不占视觉空间；
 * 点击标签预览（可预览时）、旁挂极小下载图标，多个标签横向排列可换行。
 *
 * 纯展示增强验收：附件走 with('files') 预加载避免 N+1；多对多 / 上传 / 校验 /
 * 筛选 / 分页 / CSV / 分组 / 库存财务全部零改。
 */
class ProductListFilesTest extends TestCase
{
    use RefreshDatabase;

    /** 造一份挂到产品上的资料（多对多），返回 ProductFile。 */
    private function attachFile(Product $product, string $name, string $path, string $type = 'manual'): ProductFile
    {
        $file = ProductFile::create([
            'file_name' => $name,
            'file_path' => $path,
            'file_type' => $type,
            'file_size' => 204800,
        ]);
        $product->files()->attach($file->id);

        return $file;
    }

    /** 取 HTML 的可见文本：剔除 script/style，再剥离标签属性与标签本身。 */
    private function visibleText(string $html): string
    {
        $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        $html = (string) preg_replace('/\s+[\w:.\-]+=(?:"[^"]*"|\'[^\']*\')/', '', $html);

        return strip_tags($html);
    }

    public function test_资料列只显示类型标签且文件名仅进title(): void
    {
        $product = Product::create([
            'name' => '附件列表产品', 'code' => 'LIST-001', 'series' => 'Plater P1', 'price' => 1,
        ]);
        $file = $this->attachFile($product, '使用说明书.pdf', 'product-files/1/use.pdf', 'manual');

        $html = Livewire::test(Products::class)
            ->assertSee('资料', false)
            ->assertSee('说明书')
            ->html();

        // 可见文本只有类型标签：没有完整文件名，也没有「预览」「下载」字样。
        $visible = $this->visibleText($html);
        $this->assertStringNotContainsString('使用说明书.pdf', $visible, '文件名不再作为可见文本');
        $this->assertStringNotContainsString('预览', $visible, '不再出现预览文字');
        $this->assertStringNotContainsString('下载', $visible, '不再出现下载文字');

        // 完整文件名仍保留在 title / aria-label / download，悬停可见、功能不丢。
        $this->assertStringContainsString('title="使用说明书.pdf"', $html, '完整文件名进 title');
        $this->assertStringContainsString('aria-label="预览 使用说明书.pdf"', $html);
        $this->assertStringContainsString('aria-label="下载 使用说明书.pdf"', $html);
        $this->assertStringContainsString('download="使用说明书.pdf"', $html, '下载图标链接保留 download');

        // 点击标签本身即预览：a[target=_blank] 直接包住类型文字。
        $this->assertMatchesRegularExpression(
            '/<a\s+href="' . preg_quote($file->url(), '/') . '"[^>]*>说明书<\/a>/',
            $html,
            '可预览时标签自身就是预览链接'
        );
        $this->assertStringContainsString('target="_blank"', $html, '预览走新窗口');
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);

        // 下载入口是图标链接（无文字），且标签横向排列可换行。
        $this->assertMatchesRegularExpression(
            '/<a\s+href="' . preg_quote($file->url(), '/') . '"\s+download="使用说明书\.pdf"/',
            $html,
            '下载图标链接存在'
        );
        $this->assertStringContainsString('<svg aria-hidden="true"', $html, '下载用内联 SVG 图标');
        $this->assertStringContainsString('flex flex-wrap items-center gap-1', $html, '多标签横向排列可换行');
    }

    public function test_无附件产品显示灰色破折号(): void
    {
        Product::create(['name' => '无资料产品', 'price' => 1]);

        $html = Livewire::test(Products::class)
            ->assertSee('无资料产品')
            ->html();

        $this->assertStringContainsString('text-slate-400">—</span>', $html, '无附件显示灰色 —');
    }

    public function test_多附件标签都在且不可预览类型仅给下载(): void
    {
        $product = Product::create(['name' => '多资料产品', 'series' => 'Plater P1', 'price' => 1]);
        $this->attachFile($product, '说明书A.pdf', 'product-files/1/a.pdf', 'manual');
        $this->attachFile($product, '安全数据SDS.pdf', 'product-files/1/b.pdf', 'msds');
        $textFile = $this->attachFile($product, '其他说明.txt', 'product-files/1/c.txt', 'other');

        $html = Livewire::test(Products::class)
            ->assertSee('Plater P1（1）', false)
            ->assertSee('SDS')
            ->assertSee('说明书')
            ->assertSee('其他')
            ->html();

        // 三个类型标签都在，但完整文件名都不作为可见文字（只进 title）。
        $visible = $this->visibleText($html);
        foreach (['说明书A.pdf', '安全数据SDS.pdf', '其他说明.txt'] as $name) {
            $this->assertStringNotContainsString($name, $visible, '文件名不作为可见文本：' . $name);
            $this->assertStringContainsString('title="' . $name . '"', $html, '完整文件名进 title：' . $name);
        }
        $this->assertSame(3, substr_count($html, 'aria-label="下载 '), '每个附件各挂一个下载图标');

        $this->assertFalse($textFile->isPreviewable(), 'txt 不可预览');
        $this->assertSame('其他', $textFile->typeLabel());

        // 不可预览的附件：标签是普通 span（不是预览 a 链接），下载图标仍在。
        $this->assertMatchesRegularExpression(
            '/<span\s+title="其他说明\.txt"[^>]*>\s*其他\s*<\/span>/',
            $html,
            '不可预览的标签是普通 span'
        );
        $this->assertStringNotContainsString('>其他</a>', $html, '不可预览的标签不包预览链接');
        $this->assertStringContainsString('download="其他说明.txt"', $html, '不可预览类型仍保留下载');
    }

    public function test_资料标签统一品牌胶囊风格且深浅色适配(): void
    {
        $product = Product::create(['name' => '风格产品', 'series' => 'Plater P1', 'price' => 1]);
        $this->attachFile($product, '手册.pdf', 'product-files/s/a.pdf', 'manual');
        $this->attachFile($product, '安全表.pdf', 'product-files/s/b.pdf', 'msds');
        $this->attachFile($product, '备注.txt', 'product-files/s/c.txt', 'other');

        $html = Livewire::test(Products::class)->html();

        // 可预览/不可预览的标签共用同一套品牌胶囊与暗色配色，风格不割裂。
        // v5.4.1：手机端收紧为小号淡底标签；桌面 md 断点恢复原尺寸
        $pill = 'rounded-full bg-brand-50 px-1.5 py-px text-[10px] font-semibold leading-4 text-brand-700';
        $this->assertSame(3, substr_count($html, $pill), '三个类型标签风格统一');
        $this->assertSame(3, substr_count($html, 'md:px-2 md:py-0.5 md:text-[11px]'), '桌面端恢复原尺寸');
        $this->assertSame(3, substr_count($html, 'dark:bg-brand-900/30 dark:text-brand-300'), '暗色配色统一');
        $this->assertStringContainsString('flex flex-wrap items-center gap-1', $html, '标签横向排列可换行');
        $this->assertStringContainsString('hover:bg-brand-100', $html, '可预览标签有悬停反馈');
        $this->assertStringContainsString('h-4 w-4 shrink-0', $html, '下载图标极小且不挤压标签');
    }

    public function test_表头分组与空态colspan为11(): void
    {
        // 空库：桌面表头仍是 11 列（含资料列），空态 colspan=11（v5.1.0 卡片式后 td 追加响应式 class）。
        $emptyHtml = Livewire::test(Products::class)->html();
        $this->assertSame(11, substr_count($emptyHtml, '<th class="px-4 py-3'), '表头列数 10 → 11');
        $this->assertStringContainsString('<td colspan="11"', $emptyHtml, '空态 colspan 10 → 11');
        $this->assertStringContainsString('block w-full min-w-0 text-left text-sm md:table', $emptyHtml, '手机卡片 / 桌面表格双形态保留');

        // 有数据：分组标题行 colspan=11，桌面样式 md:px-4 md:py-2.5 恢复，原有 11 列业务字段仍在。
        Product::create(['name' => '列数校验产品', 'series' => 'Plater P1', 'price' => 1]);
        $html = Livewire::test(Products::class)->html();
        $this->assertStringContainsString('<th colspan="11" class="block px-2 py-1.5', $html);
        $this->assertStringContainsString('md:table-cell md:px-4 md:py-2.5', $html);
        foreach (['编号', '产品名称', '分类', '系列', '规格', '单位', '标准售价', '成本价', '默认供应商', '资料', '操作'] as $header) {
            $this->assertStringContainsString('>' . $header . '</th>', $html, '表头字段：' . $header);
        }
    }

    public function test_筛选分页与CSV导出无回归(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            Product::create([
                'name' => sprintf('LIST%02d', $i), 'category' => '镀液', 'series' => 'Bulk', 'price' => 1,
            ]);
        }

        $component = Livewire::test(Products::class);
        $this->assertSame(15, $component->viewData('products')->count(), '分页仍为每页 15 条');
        $this->assertSame(2, $component->viewData('products')->lastPage());
        $component->call('gotoPage', 2)->assertSee('LIST16')->assertDontSee('LIST01');

        // 筛选仍与分组/展示叠加。
        $component->set('search', 'LIST16')->assertSee('LIST16')->assertDontSee('LIST01');

        // CSV 导出列不变：10 列，不出现「资料」列，新增预加载不影响导出。
        $csvComponent = app(Products::class);
        $response = $csvComponent->exportCsv();
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringContainsString('默认供应商', $csv);
        $this->assertStringContainsString('LIST01', $csv);
        $this->assertStringNotContainsString('资料', $csv, '资料列不进 CSV');
    }

    public function test_附件预加载避免N加1且渲染零写库(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $product = Product::create([
                'name' => sprintf('PRE%02d', $i), 'series' => 'Bulk', 'price' => 1,
            ]);
            $this->attachFile($product, sprintf('资料%d.pdf', $i), 'product-files/x/' . $i . '.pdf');
        }

        $queries = [];
        $writes = [];
        DB::listen(function ($query) use (&$queries, &$writes) {
            $queries[] = $query->sql;
            $verb = strtolower(ltrim($query->sql));
            if (str_starts_with($verb, 'insert') || str_starts_with($verb, 'update') || str_starts_with($verb, 'delete')) {
                $writes[] = $query->sql;
            }
        });

        $component = Livewire::test(Products::class);

        foreach ($component->viewData('products') as $product) {
            $this->assertTrue($product->relationLoaded('files'), '附件关系必须已预加载');
        }

        // 读取附件的 SQL 固定为 2 条（pivot + product_files 的 whereIn），不随产品数增长。
        $fileReads = array_values(array_filter($queries, function (string $sql): bool {
            return str_contains($sql, 'product_file_product') || str_contains($sql, 'product_files');
        }));
        $this->assertLessThanOrEqual(2, count($fileReads), '附件必须 with 预加载，不得逐行查询 N+1');

        // 纯展示：列表渲染期间不写任何库（库存 / 财务零写）。
        $this->assertSame([], $writes, '列表页为纯展示，不得写库存/财务/任何业务表');
    }
}
