<?php

namespace Tests\Feature;

use App\Livewire\ProductForm;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 产品表单：空价格修复、save() 向后兼容入口、两步向导与附件多选验收。
 */
class ProductFormWizardTest extends TestCase
{
    use RefreshDatabase;

    public function test_空价格新建不再报错且落库零元页面显示零元(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '空价产品')
            ->set('price', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', ['name' => '空价产品', 'price' => '0.00']);

        $product = Product::where('name', '空价产品')->firstOrFail();
        $this->get(route('products.show', $product->id))
            ->assertOk()
            ->assertSee('¥0.00', false);
    }

    public function test_null价格新建同样落零且成本空值仍为null(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '空值产品')
            ->set('price', null)
            ->set('cost', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $product = Product::where('name', '空值产品')->firstOrFail();
        $this->assertSame('0.00', $product->price);
        $this->assertNull($product->cost, 'cost 的 nullable 逻辑必须保持原样');
    }

    public function test_填写价格仍按两位小数落库(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '有价产品')
            ->set('price', '12.5')
            ->set('cost', '8')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', [
            'name' => '有价产品', 'price' => '12.50', 'cost' => '8.00',
        ]);
    }

    public function test_编辑产品空价格正常保存且其他字段不受影响(): void
    {
        $product = Product::create([
            'name' => '原有产品', 'code' => 'EDIT-001', 'category' => '镀液',
            'series' => 'Plater', 'spec' => '25L', 'unit' => '桶', 'price' => 12.5,
            'cost' => 8, 'supplier' => '某供应商', 'remark' => '原备注',
        ]);

        Livewire::test(ProductForm::class, ['id' => $product->id])
            ->set('price', '')
            ->set('remark', '改后备注')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $product->refresh();
        $this->assertSame('0.00', $product->price);
        $this->assertSame('改后备注', $product->remark);
        $this->assertSame('EDIT-001', $product->code);
        $this->assertSame('镀液', $product->category);
        $this->assertSame('Plater', $product->series);
        $this->assertSame('25L', $product->spec);
        $this->assertSame('桶', $product->unit);
        $this->assertSame('8.00', $product->cost);
        $this->assertSame('某供应商', $product->supplier);
        $this->assertSame(1, Product::count(), '编辑不得重复创建产品');
    }

    public function test_save兼容入口保留校验埋点与跳转语义(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '兼容产品')
            ->set('price', '10')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $product = Product::where('name', '兼容产品')->firstOrFail();
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_CREATE,
            'subject_type' => 'product',
            'subject_id' => $product->id,
            'subject_label' => '兼容产品',
        ]);

        Livewire::test(ProductForm::class, ['id' => $product->id])
            ->set('name', '兼容产品改名')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_UPDATE,
            'subject_type' => 'product',
            'subject_id' => $product->id,
        ]);
        $this->assertSame(1, Product::count());

        Livewire::test(ProductForm::class)
            ->set('name', '')
            ->call('save')
            ->assertHasErrors(['name']);

        Livewire::test(ProductForm::class)
            ->set('name', '负价产品')
            ->set('price', '-1')
            ->call('save')
            ->assertHasErrors(['price']);

        $this->assertSame(1, Product::count(), '校验失败不得落库');
    }

    public function test_第1步未点下一步就离开不创建产品且前进被忽略(): void
    {
        Livewire::test(ProductForm::class)
            ->set('name', '半成品')
            ->set('remark', '仅填写未保存')
            ->call('previousStep')
            ->assertSet('currentStep', 1)
            ->call('goToStep', 2)
            ->assertSet('currentStep', 1)
            ->call('goToStep', 0)
            ->assertSet('currentStep', 1);

        $this->assertDatabaseMissing('products', ['name' => '半成品']);
        $this->assertSame(0, Product::count());
    }

    public function test_步骤切换与完成均不重复落库(): void
    {
        $wizard = Livewire::test(ProductForm::class)
            ->set('name', '切换成品')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2);

        $productId = $wizard->get('productId');
        $logCount = ActivityLog::where('subject_type', 'product')->count();
        $this->assertSame(1, $logCount, '第 1 步只应有一条创建埋点');

        $wizard->call('previousStep')
            ->assertSet('currentStep', 1)
            ->call('goToStep', 2)
            ->assertSet('currentStep', 2)
            ->call('finishWizard')
            ->assertRedirect(route('products.show', $productId));

        $this->assertSame(1, Product::count());
        $this->assertSame($logCount, ActivityLog::where('subject_type', 'product')->count());
    }

    public function test_编辑模式定位第1步回填且再次下一步只更新不重复创建(): void
    {
        $product = Product::create([
            'name' => '待编辑产品', 'code' => 'EDIT-WIZ', 'category' => '镀液',
            'series' => 'Plater', 'spec' => '25L', 'unit' => '桶', 'price' => 12.5,
            'cost' => 8, 'supplier' => '原供应商', 'remark' => '原备注',
        ]);

        Livewire::test(ProductForm::class, ['id' => $product->id])
            ->assertSet('currentStep', 1)
            ->assertSet('productId', $product->id)
            ->assertSet('name', '待编辑产品')
            ->assertSet('code', 'EDIT-WIZ')
            ->assertSet('category', '镀液')
            ->assertSet('series', 'Plater')
            ->assertSet('spec', '25L')
            ->assertSet('unit', '桶')
            ->assertSet('price', '12.50')
            ->assertSet('cost', '8.00')
            ->assertSet('supplier', '原供应商')
            ->assertSet('remark', '原备注')
            ->set('name', '编辑后名称')
            ->call('saveAndContinue')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 2);

        $this->assertSame(1, Product::count(), '编辑模式不得重复创建产品');
        $product->refresh();
        $this->assertSame('编辑后名称', $product->name);
        $this->assertSame('EDIT-WIZ', $product->code);
        $this->assertSame('8.00', $product->cost);
    }

    public function test_第2步上传方法名为uploadWizardFile且校验与路径规则不变(): void
    {
        Storage::fake('public');

        $reflection = new \ReflectionClass(ProductForm::class);
        $this->assertTrue($reflection->hasMethod('uploadWizardFile'));
        $this->assertFalse($reflection->hasMethod('upload'), '禁止使用 Livewire 内部同名方法 upload');
        $source = (string) file_get_contents($reflection->getFileName());
        $this->assertStringContainsString('function uploadWizardFile(', $source);
        $this->assertStringNotContainsString('function upload(', $source);

        $wizard = Livewire::test(ProductForm::class)
            ->set('name', '上传成品')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2)
            ->set('uploadFileType', 'msds')
            ->set('uploadFile', UploadedFile::fake()->create('安全说明.pdf', 12, 'application/pdf'))
            ->call('uploadWizardFile')
            ->assertHasNoErrors();

        $productId = $wizard->get('productId');
        /** @var ProductFile $file */
        $file = Product::findOrFail($productId)->files()->firstOrFail();
        $this->assertSame('msds', $file->file_type);
        $this->assertSame('安全说明.pdf', $file->file_name);
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $productId . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        Storage::disk('public')->assertExists($file->file_path);
        $wizard->assertSet('uploadFile', null);

        // 白名单未放宽：非法扩展名不得落库。
        $wizard->set('uploadFile', UploadedFile::fake()->create('病毒.exe', 8, 'application/octet-stream'))
            ->call('uploadWizardFile')
            ->assertHasErrors(['uploadFile']);
        $this->assertSame(1, Product::findOrFail($productId)->files()->count());
    }

    public function test_两步向导页面与保存兼容共用同一路由且步骤指示器齐全(): void
    {
        $this->get(route('products.create'))
            ->assertOk()
            ->assertSee('新增产品')
            ->assertSee('基本信息')
            ->assertSee('上传资料')
            ->assertSee('goToStep(1)', false)
            ->assertSee('goToStep(2)', false);

        $product = Product::create(['name' => '页面产品']);
        $this->get(route('products.edit', $product->id))
            ->assertOk()
            ->assertSee('编辑产品')
            ->assertSee('基本信息');
    }

    // ---------------------------------------------------------------------
    // T03 / R4：两步向导收口与多选资料
    // ---------------------------------------------------------------------

    public function test_两步走通默认勾选可多勾且完成跳档案页(): void
    {
        Storage::fake('public');
        $other = Product::create(['name' => '向导另一产品', 'price' => 1]);

        $wizard = Livewire::test(ProductForm::class)
            ->assertSet('currentStep', 1)
            ->set('name', '两步成品')
            ->set('price', '')
            ->call('saveAndContinue')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 2);

        $productId = $wizard->get('productId');
        $this->assertNotNull($productId, '第 1 步下一步必须拿到产品 id');
        $wizard->assertSet('attachedProductIds', [$productId]); // 新建拿到 id 后补默认勾选
        $this->assertDatabaseHas('products', ['id' => $productId, 'name' => '两步成品', 'price' => '0.00']);

        $wizard->set('attachedProductIds', [$productId, $other->id])
            ->set('uploadFileType', 'manual')
            ->set('uploadFile', UploadedFile::fake()->create('向导说明.pdf', 12, 'application/pdf'))
            ->call('uploadWizardFile')
            ->assertHasNoErrors();

        $this->assertSame(1, ProductFile::count(), '一份本体');
        $this->assertSame(2, DB::table('product_file_product')->count(), '两条 link');
        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $productId . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        Storage::disk('public')->assertExists($file->file_path);

        $wizard->call('finishWizard')->assertRedirect(route('products.show', $productId));
        $this->assertSame(2, Product::count(), '向导只创建成品，另一条是辅助产品');
        $this->assertSame(
            1,
            ActivityLog::where('action', ActivityLog::ACTION_CREATE)->where('subject_type', 'product')->count()
        );
        // 纯产品资料操作，零写库存 / 记账 / 财务。
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('purchase_records', 0);
        $this->assertDatabaseCount('sales_records', 0);
    }

    public function test_第2步可跳过且完成不重复落库(): void
    {
        $wizard = Livewire::test(ProductForm::class)
            ->set('name', '跳过成品')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2)
            ->set('attachedProductIds', [])
            ->call('finishWizard');

        $product = Product::where('name', '跳过成品')->firstOrFail();
        $wizard->assertRedirect(route('products.show', $product->id));
        $this->assertSame(0, ProductFile::count());
        $this->assertSame(0, DB::table('product_file_product')->count());
        $this->assertSame(1, Product::count());
    }

    public function test_回退不清空已填已存且越界步骤与nextStep均无效(): void
    {
        $reflection = new \ReflectionClass(ProductForm::class);
        $this->assertFalse($reflection->hasMethod('nextStep'), '两步收口后 nextStep 应删除');

        $wizard = Livewire::test(ProductForm::class)
            ->set('name', '回退成品')
            ->set('price', '5')
            ->set('supplier', '回退供应商')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2);

        $productId = $wizard->get('productId');
        $wizard->call('previousStep')
            ->assertSet('currentStep', 1)
            ->assertSet('name', '回退成品')
            ->assertSet('price', '5')
            ->assertSet('supplier', '回退供应商')
            ->call('goToStep', 3)
            ->assertSet('currentStep', 1)
            ->call('goToStep', 2)
            ->assertSet('currentStep', 2);

        $this->assertDatabaseHas('products', [
            'id' => $productId, 'name' => '回退成品', 'supplier' => '回退供应商',
        ]);
        $this->assertSame(1, Product::count());
    }

    public function test_编辑态默认勾选当前产品且再次下一步只更新不重复创建(): void
    {
        $product = Product::create(['name' => '编辑勾产品', 'price' => 1]);

        $wizard = Livewire::test(ProductForm::class, ['id' => $product->id])
            ->assertSet('attachedProductIds', [$product->id])
            ->set('name', '编辑勾产品改名')
            ->call('saveAndContinue')
            ->assertSet('currentStep', 2);

        $this->assertSame(1, Product::count(), '编辑模式不得重复创建产品');
        $product->refresh();
        $this->assertSame('编辑勾产品改名', $product->name);
        $wizard->assertSet('attachedProductIds', [$product->id]);
    }
}
