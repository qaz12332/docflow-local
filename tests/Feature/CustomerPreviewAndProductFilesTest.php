<?php

namespace Tests\Feature;

use App\Livewire\ProductForm;
use App\Livewire\ProductShow;
use App\Livewire\Products;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T04（R4 + R5）验收：客户文件直接预览、产品系列、产品附件与路由。
 */
class CustomerPreviewAndProductFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_客户证件显示类型标签大小且预览与下载并存(): void
    {
        $customer = Customer::create(['name' => '预览客户']);
        $file = CustomerFile::create([
            'customer_id' => $customer->id,
            'file_name' => '营业执照-预览.pdf',
            'file_path' => 'customer-files/' . $customer->id . '/license-preview.pdf',
            'file_type' => 'license',
            'file_size' => 204800,
        ]);

        $html = (string) $this->get(route('customers.show', $customer->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('营业执照', $html);
        $this->assertStringContainsString('营业执照-预览.pdf', $html);
        $this->assertStringContainsString('200 KB', $html);
        $this->assertStringContainsString('预览', $html);
        $this->assertStringContainsString('下载', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('download=', $html);
        $this->assertStringContainsString($file->url(), $html);
    }

    public function test_客户文件仅图片与pdf可预览(): void
    {
        $file = new CustomerFile(['file_path' => 'customer-files/1/license.jpg', 'file_type' => 'license']);
        $pdf = new CustomerFile(['file_path' => 'customer-files/1/invoice.pdf', 'file_type' => 'invoice_info']);
        $text = new CustomerFile(['file_path' => 'customer-files/1/note.txt', 'file_type' => 'other']);

        $this->assertTrue($file->isPreviewable());
        $this->assertTrue($pdf->isPreviewable());
        $this->assertFalse($text->isPreviewable());
    }

    public function test_产品表单可填写系列且编辑时回读(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '系列测试产品')
            ->set('category', '镀液')
            ->set('price', '10')
            ->set('series', 'Plater 系列')
            ->call('save')
            ->assertRedirect(route('products.index'));

        $product = Product::where('name', '系列测试产品')->firstOrFail();
        $this->assertSame('Plater 系列', $product->series);

        Livewire::test(ProductForm::class, ['id' => $product->id])
            ->assertSet('series', 'Plater 系列');
    }

    public function test_产品系列超长时校验失败且不写入(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '超长系列产品')
            ->set('series', str_repeat('长', 61))
            ->call('save')
            ->assertHasErrors(['series']);

        $this->assertDatabaseMissing('products', ['name' => '超长系列产品']);
    }

    public function test_系列与分类筛选可叠加且互不干扰(): void
    {
        Product::create(['name' => '叠加测试-A', 'category' => '镀液', 'series' => 'Plater A', 'price' => 1]);
        Product::create(['name' => '叠加测试-B', 'category' => '镀液', 'series' => 'Plater B', 'price' => 1]);
        Product::create(['name' => '叠加测试-C', 'category' => '添加剂', 'series' => 'Plater A', 'price' => 1]);

        $component = Livewire::test(Products::class)
            ->set('filterSeries', 'Plater A');

        $component->assertSee('叠加测试-A')->assertSee('叠加测试-C')->assertDontSee('叠加测试-B');

        // 叠加分类后，仅保留同时满足两个条件的产品。
        $component->set('filterCategory', '镀液')
            ->assertSee('叠加测试-A')
            ->assertDontSee('叠加测试-B')
            ->assertDontSee('叠加测试-C');

        // 清空分类后系列筛选仍生效，两个筛选条件互不影响。
        $component->set('filterCategory', '')
            ->assertSee('叠加测试-C')
            ->assertDontSee('叠加测试-B');
    }

    public function test_产品CSV导出包含系列列并遵守系列筛选(): void
    {
        Product::create(['name' => 'CSV测试-A', 'category' => '镀液', 'series' => 'Plater A', 'price' => 1]);
        Product::create(['name' => 'CSV测试-B', 'category' => '镀液', 'series' => 'Plater B', 'price' => 1]);

        $component = app(Products::class);
        $component->filterSeries = 'Plater A';
        $response = $component->exportCsv();

        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString('系列', $csv);
        $this->assertStringContainsString('CSV测试-A', $csv);
        $this->assertStringContainsString('Plater A', $csv);
        $this->assertStringNotContainsString('CSV测试-B', $csv);
    }

    public function test_产品附件可上传预览下载并删除(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => '附件测试产品', 'code' => 'ATT-001', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->set('uploadFileType', 'manual')
            ->set('uploadFile', UploadedFile::fake()->create('说明书.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors()
            ->assertSee('说明书.pdf')
            ->assertSee('说明书')
            ->assertSee('预览')
            ->assertSee('target="_blank"', false)
            ->assertDontSee('download=', false)
            ->assertDontSee('aria-label="下载', false);

        $this->assertDatabaseHas('product_files', [
            'file_name' => '说明书.pdf',
            'file_type' => 'manual',
        ]);

        /** @var ProductFile $file */
        $file = $product->files()->firstOrFail();
        $this->assertDatabaseHas('product_file_product', [
            'file_id' => $file->id,
            'product_id' => $product->id,
        ]);
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $product->id . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        $this->assertTrue(Storage::disk('public')->exists($file->file_path));

        $html = (string) $this->get(route('products.show', $product->id))->assertOk()->getContent();
        $this->assertStringContainsString($file->url(), $html);
        $this->assertStringContainsString('SDS', $html); // 上传区的 msds 类型标签

        $path = $file->file_path;
        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->call('deleteFile', $file->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('product_files', ['id' => $file->id]);
        $this->assertFalse(Storage::disk('public')->exists($path));
    }

    public function test_非白名单扩展名附件上传被拒绝(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => '拒绝附件产品', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->set('uploadFileType', 'other')
            ->set('uploadFile', UploadedFile::fake()->create('病毒.exe', 8, 'application/octet-stream'))
            ->call('uploadAttachment')
            ->assertHasErrors(['uploadFile']);

        $this->assertSame(0, $product->files()->count());
        $this->assertSame(0, DB::table('product_file_product')->count());
    }

    public function test_产品详情路由不破坏新建与编辑路由(): void
    {
        $product = Product::create(['name' => '路由测试产品', 'price' => 1]);

        $this->get('/products/create')->assertOk()->assertSee('新增产品');
        $this->get('/products/' . $product->id . '/edit')->assertOk()->assertSee('编辑产品');
        $this->get(route('products.show', $product->id))->assertOk()->assertSee('路由测试产品');
        $this->assertSame(url('/products/' . $product->id), route('products.show', $product->id));
    }

    public function test_多对多附件与既有路由共存(): void
    {
        Storage::fake('public');
        $product = Product::create(['name' => '共存产品', 'code' => 'COEX-001', 'price' => 1]);
        $other = Product::create(['name' => '共存另一产品', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->set('attachedProductIds', [$product->id, $other->id])
            ->set('uploadFileType', 'msds')
            ->set('uploadFile', UploadedFile::fake()->create('安全说明.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors()
            ->assertSee('安全说明.pdf')
            ->assertSee('共存产品')
            ->assertSee('共存另一产品')
            ->assertSee('适用产品');

        /** @var ProductFile $file */
        $file = $product->files()->firstOrFail();
        $this->assertSame(2, DB::table('product_file_product')->count());
        $this->assertSame(2, $file->products()->count());
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $product->id . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        Storage::disk('public')->assertExists($file->file_path);

        // 两份产品档案均可见该资料；既有新增 / 编辑路由不受影响。
        $this->get(route('products.show', $other->id))->assertOk()->assertSee('安全说明.pdf');
        $this->get('/products/create')->assertOk()->assertSee('新增产品');
        $this->get('/products/' . $product->id . '/edit')->assertOk()->assertSee('编辑产品');

        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->assertSee('编辑适用产品') // 非编辑态显示入口
            ->call('editFileProducts', $file->id)
            ->assertDontSee('编辑适用产品') // 展开后入口收起，改为保存/取消
            ->assertSee('保存')
            ->assertSee('取消')
            ->call('cancelFileProductsEdit');

        $path = $file->file_path;
        Livewire::test(ProductShow::class, ['id' => $other->id])
            ->call('deleteFile', $file->id)
            ->assertHasNoErrors();
        $this->assertDatabaseMissing('product_files', ['id' => $file->id]);
        $this->assertSame(0, DB::table('product_file_product')->count());
        Storage::disk('public')->assertMissing($path);
    }
}
