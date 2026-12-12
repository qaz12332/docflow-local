<?php

namespace Tests\Feature;

use App\Livewire\Products;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.0.0 R3 / T04：产品列表按系列分组。
 *
 * 分组只作用于当前 paginate(15) 页集合：组内保持 orderBy('name')，
 * 命名组按键排序、"未分组"排最后；筛选/分页/CSV/series 字段零回归，
 * 不建系列实体、不建空壳产品。
 */
class ProductGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_同系列聚组组内按名称排序且未分组排最后(): void
    {
        // 乱序插入：未分组产品名字最前、同系列两条名字不相邻，验证分组与组内排序均由组件完成。
        Product::create(['name' => 'AAA 无系列', 'series' => null, 'price' => 1]);
        Product::create(['name' => 'ZZZ P1 二号', 'series' => 'Plater P1', 'price' => 1]);
        Product::create(['name' => 'BBB P1 一号', 'series' => 'Plater P1', 'price' => 1]);
        Product::create(['name' => 'MMM P2 三号', 'series' => 'Plater P2', 'price' => 1]);

        $component = Livewire::test(Products::class);
        $grouped = $component->viewData('groupedProducts');

        $this->assertSame(
            ['Plater P1', 'Plater P2', '未分组'],
            $grouped->keys()->all(),
            '命名组按键排序，未分组必须排最后'
        );
        $this->assertSame(
            ['BBB P1 一号', 'ZZZ P1 二号'],
            $grouped->get('Plater P1')->pluck('name')->all(),
            '组内保持 orderBy(name)'
        );
        $this->assertSame(['MMM P2 三号'], $grouped->get('Plater P2')->pluck('name')->all());
        $this->assertSame(['AAA 无系列'], $grouped->get('未分组')->pluck('name')->all());

        // 标题行渲染：系列名 + 本组条数。
        $component->assertSee('Plater P1（2）', false)
            ->assertSee('Plater P2（1）', false)
            ->assertSee('未分组（1）', false)
            ->assertSee('BBB P1 一号');

        $this->assertSame(4, Product::count(), '分组不得创建空壳产品');
    }

    public function test_纯空白系列归未分组且trim后同系列合并为一组(): void
    {
        Product::create(['name' => '空白系列', 'series' => '   ', 'price' => 1]);
        Product::create(['name' => '带空格A', 'series' => '  镀镍  ', 'price' => 1]);
        Product::create(['name' => '带空格B', 'series' => '镀镍', 'price' => 1]);

        $grouped = Livewire::test(Products::class)->viewData('groupedProducts');

        $this->assertSame(['镀镍', '未分组'], $grouped->keys()->all());
        $this->assertSame(
            ['带空格A', '带空格B'],
            $grouped->get('镀镍')->pluck('name')->all(),
            'trim 后同名系列归一组合并，组内仍按 name 排序'
        );
        $this->assertSame(['空白系列'], $grouped->get('未分组')->pluck('name')->all(), '纯空白 series 归未分组');
    }

    public function test_系列分类搜索筛选与分组叠加且标题计数随筛选变化(): void
    {
        Product::create(['name' => '筛选A', 'category' => '镀液', 'series' => 'Plater P1', 'price' => 1]);
        Product::create(['name' => '筛选B', 'category' => '镀液', 'series' => 'Plater P2', 'price' => 1]);
        Product::create(['name' => '筛选C', 'category' => '添加剂', 'series' => 'Plater P1', 'price' => 1]);

        $component = Livewire::test(Products::class)->set('filterSeries', 'Plater P1');
        $grouped = $component->viewData('groupedProducts');
        $this->assertSame(['Plater P1'], $grouped->keys()->all());
        $this->assertSame(['筛选A', '筛选C'], $grouped->get('Plater P1')->pluck('name')->all());
        $component->assertSee('Plater P1（2）', false)
            ->assertSee('筛选A')
            ->assertSee('筛选C')
            ->assertDontSee('筛选B');

        // 叠加分类筛选：只剩一组一条，标题计数同步变化。
        $component->set('filterCategory', '镀液');
        $grouped = $component->viewData('groupedProducts');
        $this->assertSame(['Plater P1'], $grouped->keys()->all());
        $this->assertSame(['筛选A'], $grouped->get('Plater P1')->pluck('name')->all());
        $component->assertSee('Plater P1（1）', false)->assertDontSee('筛选C');

        // 清空分类后叠加搜索，分组仍生效。
        $component->set('filterCategory', '')->set('search', '筛选C');
        $grouped = $component->viewData('groupedProducts');
        $this->assertSame(['Plater P1'], $grouped->keys()->all());
        $this->assertSame(['筛选C'], $grouped->get('Plater P1')->pluck('name')->all());
        $component->assertSee('Plater P1（1）', false)->assertSee('筛选C')->assertDontSee('筛选A');
    }

    public function test_分页每页独立分组且翻页重新分组(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            Product::create([
                'name' => sprintf('P%02d', $i),
                'series' => $i <= 14 ? 'Bulk A' : 'Bulk B',
                'price' => 1,
            ]);
        }

        $component = Livewire::test(Products::class);
        $products = $component->viewData('products');
        $grouped = $component->viewData('groupedProducts');
        $this->assertSame(15, $products->count(), '每页仍是 15 条');
        $this->assertSame(2, $products->lastPage(), '16 条应为 2 页');
        $this->assertSame(['Bulk A', 'Bulk B'], $grouped->keys()->all());
        $this->assertCount(14, $grouped->get('Bulk A'));
        $this->assertCount(1, $grouped->get('Bulk B'));
        $component->assertSee('Bulk A（14）', false)->assertSee('Bulk B（1）', false)->assertDontSee('P16');

        // 翻到第 2 页：只剩 Bulk B 一组，重新分组且不含上一页产品。
        // Livewire 4 分页页码存于 $paginators，须走 gotoPage() 而非 set('page')。
        $component->call('gotoPage', 2);
        $products = $component->viewData('products');
        $grouped = $component->viewData('groupedProducts');
        $this->assertSame(1, $products->count(), '第 2 页 1 条');
        $this->assertSame(['Bulk B'], $grouped->keys()->all());
        $this->assertSame(['P16'], $grouped->get('Bulk B')->pluck('name')->all());
        $component->assertDontSee('Bulk A（14）', false)
            ->assertSee('Bulk B（1）', false)
            ->assertSee('P16')
            ->assertDontSee('P01');
    }

    public function test_只有未分组产品时仍单组渲染并排位(): void
    {
        Product::create(['name' => '仅未分组', 'series' => null, 'price' => 1]);

        $component = Livewire::test(Products::class);
        $grouped = $component->viewData('groupedProducts');
        $this->assertSame(['未分组'], $grouped->keys()->all());
        $component->assertSee('未分组（1）', false)->assertSee('仅未分组');
    }

    public function test_空列表仍渲染空态且CSV系列列与系列筛选零回归(): void
    {
        Livewire::test(Products::class)
            ->assertSee('还没有产品档案')
            ->assertSee('全部系列');

        Product::create(['name' => 'CSV系列A', 'category' => '镀液', 'series' => 'Plater P1', 'price' => 1]);
        Product::create(['name' => 'CSV系列B', 'category' => '镀液', 'series' => 'Plater P2', 'price' => 1]);

        $component = app(Products::class);
        $component->filterSeries = 'Plater P1';
        $response = $component->exportCsv();

        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString('系列', $csv);
        $this->assertStringContainsString('CSV系列A', $csv);
        $this->assertStringContainsString('Plater P1', $csv);
        $this->assertStringNotContainsString('CSV系列B', $csv, 'CSV 系列筛选零回归');
    }
}
