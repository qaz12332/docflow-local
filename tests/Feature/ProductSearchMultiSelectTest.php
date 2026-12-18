<?php

namespace Tests\Feature;

use App\Livewire\ProductForm;
use App\Livewire\ProductShow;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.1.0 验收：适用产品由全量复选框改为搜索式多选。
 *
 * 只验证展示层交互（搜索过滤 / 切换 / 移除 / 三处视图），
 * 并回归确认上传校验、目录规范、一本体 N 条 link 与 sync 语义未变。
 */
class ProductSearchMultiSelectTest extends TestCase
{
    use RefreshDatabase;

    /** 造一条带编号 / 分类 / 系列的产品，便于覆盖三种搜索维度。 */
    private function makeProduct(string $name, string $code = '', string $category = '', string $series = ''): Product
    {
        return Product::create([
            'name' => $name,
            'code' => $code !== '' ? $code : null,
            'category' => $category !== '' ? $category : null,
            'series' => $series !== '' ? $series : null,
            'price' => 1,
        ]);
    }

    /** 取组件本次渲染的搜索结果 id（int 列表）。 */
    private function optionIds($component): array
    {
        return collect($component->viewData('productOptions'))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function test_搜索按名称编号系列过滤且大小写不敏感(): void
    {
        $current = $this->makeProduct('镀镍主剂', 'P-NI-001', '镀液', 'Plater');
        $byName = $this->makeProduct('镀锌光亮剂', 'P-ZN-002', '添加剂', 'Zinc');
        $byCode = $this->makeProduct('其他助剂', 'NI-CODE-003', '预处理');
        $this->makeProduct('无关产品', 'P-XX-004', '', 'PLATER-SERIES');

        // v5.4.3：档案页上传区已移除，搜索式多选改在「编辑产品」第二步验证。
        $component = Livewire::test(ProductForm::class, ['id' => $current->id])
            ->call('goToStep', 2);

        // 无词时不铺全量，避免上千产品一进来就卡住页面。
        $this->assertSame([], $this->optionIds($component));
        $component->assertSee('输入关键词查找产品');

        $component->set('productSearch', '镀锌');
        $this->assertSame([$byName->id], $this->optionIds($component));
        $component->assertSee('镀锌光亮剂')->assertDontSee('没有匹配的产品');

        // 小写关键词命中大写编号；小写系列命中大写系列。
        $component->set('productSearch', 'ni-code');
        $this->assertSame([$byCode->id], $this->optionIds($component));

        $component->set('productSearch', 'zinc');
        $this->assertSame([$byName->id], $this->optionIds($component));

        // 无结果显示提示；清空搜索词恢复空结果提示。
        $component->set('productSearch', 'zzz-不存在');
        $this->assertSame([], $this->optionIds($component));
        $component->assertSee('没有匹配的产品');

        $component->set('productSearch', '');
        $this->assertSame([], $this->optionIds($component));
        $component->assertSee('输入关键词查找产品');
    }

    public function test_上传区可切换和移除已选且默认勾选当前产品(): void
    {
        $current = $this->makeProduct('默认产品', 'P-D-001', '镀液');
        $other = $this->makeProduct('另一产品', 'P-O-002', '添加剂');

        // v5.4.3：改用「编辑产品」向导第二步的上传区（原档案页上传区已移除）。
        $component = Livewire::test(ProductForm::class, ['id' => $current->id])
            ->call('goToStep', 2)
            ->assertSet('attachedProductIds', [$current->id])
            ->assertSeeHtml('wire:click="removeAttachedProduct(' . $current->id . ')"');

        $component->set('productSearch', '另一')
            ->assertSeeHtml('wire:model.live.debounce.300ms="productSearch"')
            ->assertSeeHtml('wire:click="toggleAttachedProduct(' . $other->id . ')"')
            ->assertSee('已选');

        $component->call('toggleAttachedProduct', $other->id)
            ->assertSet('attachedProductIds', [$current->id, $other->id]);
        $component->call('toggleAttachedProduct', $other->id)
            ->assertSet('attachedProductIds', [$current->id]);
        $component->call('removeAttachedProduct', $current->id)
            ->assertSet('attachedProductIds', []);
    }

    public function test_编辑区搜索切换移除与sync写库均正常(): void
    {
        Storage::fake('public');
        $current = $this->makeProduct('编辑主产品', 'P-E-001', '镀液');
        $other = $this->makeProduct('编辑副产品', 'P-E-002', '添加剂');
        $third = $this->makeProduct('编辑候选产品', 'NI-CODE-003', '预处理');

        $file = ProductFile::create([
            'file_name' => '编辑资料.pdf',
            'file_path' => 'product-files/' . $current->id . '/edit.pdf',
            'file_type' => 'manual',
            'file_size' => 100,
        ]);
        $file->products()->attach([$current->id, $other->id]);

        $component = Livewire::test(ProductShow::class, ['id' => $current->id])
            ->call('editFileProducts', $file->id)
            ->assertSet('editingFileId', $file->id)
            ->assertSet('editProductIds', [$current->id, $other->id])
            ->assertSeeHtml('wire:model.live.debounce.300ms="editProductSearch"')
            ->assertSeeHtml('wire:click="removeEditProduct(' . $other->id . ')"');

        $component->set('editProductSearch', 'ni-code')
            ->assertSeeHtml('wire:click="toggleEditProduct(' . $third->id . ')"')
            ->call('toggleEditProduct', $third->id)
            ->assertSet('editProductIds', [$current->id, $other->id, $third->id])
            ->call('removeEditProduct', $other->id)
            ->assertSet('editProductIds', [$current->id, $third->id])
            ->call('updateFileProducts', $file->id)
            ->assertHasNoErrors()
            ->assertSet('editingFileId', null)
            ->assertSet('editProductSearch', '');

        $linked = $file->products()->pluck('products.id')->map(fn ($id): int => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$current->id, $third->id], $linked);
        $this->assertSame(2, DB::table('product_file_product')->count());
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('purchase_records', 0);
        $this->assertDatabaseCount('sales_records', 0);
    }

    public function test_剩余两处视图均渲染搜索框且档案页上传区已移除(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->makeProduct('批量产品' . str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }
        $current = $this->makeProduct('页面产品', 'P-P-001');

        // ① 档案页上传区已移除（v5.4.3）：详情页只展示附件预览，不再出现上传表单/选择器。
        Livewire::test(ProductShow::class, ['id' => $current->id])
            ->assertDontSeeHtml('wire:model.live.debounce.300ms="productSearch"')
            ->assertDontSee('上传附件');

        // ② 档案页行内编辑区。
        $file = ProductFile::create([
            'file_name' => '行内资料.pdf',
            'file_path' => 'product-files/' . $current->id . '/inline.pdf',
            'file_type' => 'msds',
            'file_size' => 100,
        ]);
        $file->products()->attach($current->id);

        Livewire::test(ProductShow::class, ['id' => $current->id])
            ->call('editFileProducts', $file->id)
            ->assertSeeHtml('wire:model.live.debounce.300ms="editProductSearch"')
            ->assertDontSeeHtml('wire:model="editProductIds"')
            ->assertDontSee('批量产品30');

        // ③ 新建向导第 2 步。
        Livewire::test(ProductForm::class)
            ->set('name', '向导页面产品')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2)
            ->assertSeeHtml('wire:model.live.debounce.300ms="productSearch"')
            ->assertDontSeeHtml('wire:model="attachedProductIds"')
            ->assertDontSee('批量产品30');
    }

    public function test_搜索勾选后上传仍写一本体两link且目录取首个已选(): void
    {
        Storage::fake('public');
        $current = $this->makeProduct('上传产品', 'P-U-001', '镀液');
        $other = $this->makeProduct('共享产品', 'P-U-002', '添加剂');

        Livewire::test(ProductShow::class, ['id' => $current->id])
            ->set('productSearch', '共享')
            ->call('toggleAttachedProduct', $other->id)
            ->set('uploadFileType', 'manual')
            ->set('uploadFile', UploadedFile::fake()->create('搜索上传.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        $this->assertSame(1, ProductFile::count());
        $this->assertSame(2, DB::table('product_file_product')->count());
        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $this->assertEqualsCanonicalizing([$current->id, $other->id], $this->linkedIds($file));
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $current->id . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        Storage::disk('public')->assertExists($file->file_path);
    }

    public function test_移除默认当前产品后可用其他产品上传且校验仍生效(): void
    {
        Storage::fake('public');
        $current = $this->makeProduct('主产品');
        $other = $this->makeProduct('替代产品');

        $component = Livewire::test(ProductShow::class, ['id' => $current->id])
            ->call('removeAttachedProduct', $current->id)
            ->set('uploadFile', UploadedFile::fake()->create('替代.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasErrors(['attachedProductIds']);

        $this->assertSame(0, ProductFile::count());

        $component->call('toggleAttachedProduct', $other->id)
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        $this->assertSame(1, DB::table('product_file_product')->count());
        $this->assertSame($other->id, (int) DB::table('product_file_product')->value('product_id'));
    }

    public function test_向导第2步搜索勾选后上传写库不变(): void
    {
        Storage::fake('public');
        $other = $this->makeProduct('向导共享产品', 'P-W-002');

        $wizard = Livewire::test(ProductForm::class)
            ->set('name', '向导搜索产品')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2);
        $productId = $wizard->get('productId');

        $wizard->set('productSearch', '向导共享')
            ->assertSeeHtml('wire:click="toggleAttachedProduct(' . $other->id . ')"')
            ->call('toggleAttachedProduct', $other->id)
            ->assertSet('attachedProductIds', [$productId, $other->id])
            ->set('uploadFileType', 'msds')
            ->set('uploadFile', UploadedFile::fake()->create('向导搜索.pdf', 12, 'application/pdf'))
            ->call('uploadWizardFile')
            ->assertHasNoErrors();

        $this->assertSame(1, ProductFile::count());
        $this->assertSame(2, DB::table('product_file_product')->count());
        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $productId . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        $wizard->call('finishWizard')->assertRedirect(route('products.show', $productId));
    }

    public function test_上传方法名与禁用名保持不变(): void
    {
        foreach ([
            ProductShow::class => 'uploadAttachment',
            ProductForm::class => 'uploadWizardFile',
        ] as $class => $method) {
            $reflection = new \ReflectionClass($class);
            $this->assertTrue($reflection->hasMethod($method), $class . ' 缺少 ' . $method);
            $this->assertFalse($reflection->hasMethod('upload'), $class . ' 不得使用同名 upload');
        }
    }

    /** 取资料当前已挂产品 id（排序后比较，避免 pivot 顺序干扰）。 */
    private function linkedIds(ProductFile $file): array
    {
        $ids = $file->products()->pluck('products.id')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }
}
