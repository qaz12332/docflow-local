<?php

namespace Tests\Feature;

use App\Livewire\ProductShow;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.0.0 验收：T01 底座（000004 / 000005 双起点迁移、幂等、回滚可逆）+ T03 多对多 CRUD。
 *
 * RefreshDatabase 先把库跑到 v2.0 终态；setUp() 手动 down 两步回到 v1.9 起点
 * （product_files 含 product_id、product_additives 存在且无 dosage），
 * 这样每个用例都能精确模拟「本地 v1.9」或「现场 v1.7 无台账表」两种起点。
 * T03 的 CRUD 用例先调 upgradeToV2() 升到 v2.0 终态再跑。
 */
class ProductFileSharingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 回到 v1.9 起点：重建台账表（000005 down）→ 加回 product_id 并删中间表（000004 down）。
        $this->migration(5)->down();
        $this->migration(4)->down();
    }

    /** 取指定编号迁移的新鲜实例（require 每次返回新的匿名类实例）。 */
    private function migration(int $number): Migration
    {
        $files = [
            3 => '2026_12_12_000003_drop_dosage_from_product_additives_table.php',
            4 => '2026_12_12_000004_create_product_file_product_and_migrate.php',
            5 => '2026_12_12_000005_drop_product_additives_table.php',
        ];

        return require database_path('migrations/' . $files[$number]);
    }

    /** 建一条旧一对一结构附件（含 product_id）。 */
    private function insertLegacyFile(int $productId, string $name): int
    {
        return (int) DB::table('product_files')->insertGetId([
            'product_id' => $productId,
            'file_name' => $name,
            'file_path' => 'product-files/' . $productId . '/legacy-' . $name,
            'file_type' => 'manual',
            'file_size' => 1024,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_迁移终态中间表结构与索引齐备(): void
    {
        $this->migration(4)->up();
        $this->migration(5)->up();

        $this->assertTrue(Schema::hasTable('product_file_product'), '缺少中间表');
        foreach (['id', 'file_id', 'product_id', 'created_at', 'updated_at'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('product_file_product', $column),
                "中间表缺列：{$column}"
            );
        }

        $pivotIndexes = collect(Schema::getIndexes('product_file_product'))->pluck('name');
        $this->assertTrue(
            $pivotIndexes->contains('product_file_product_file_id_product_id_unique'),
            '缺少 unique(file_id, product_id) 约束'
        );
        $this->assertTrue(
            $pivotIndexes->contains('product_file_product_product_id_index'),
            '缺少 index(product_id)'
        );

        $this->assertFalse(Schema::hasColumn('product_files', 'product_id'), 'product_id 列应已删除');
        $fileIndexes = collect(Schema::getIndexes('product_files'))->pluck('name');
        $this->assertFalse(
            $fileIndexes->contains('product_files_product_id_file_type_index'),
            '含 product_id 的复合索引应已删除'
        );
        $this->assertFalse(Schema::hasTable('product_additives'), '台账表应已删除');
    }

    public function test_本地起点迁移后附件零丢失且台账随表删除(): void
    {
        $productA = Product::create(['name' => '本地起点产品A', 'price' => 1]);
        $productB = Product::create(['name' => '本地起点产品B', 'price' => 1]);

        // 本地 v1.9 起点：product_additives 有 5 条台账数据。
        for ($i = 1; $i <= 5; $i++) {
            DB::table('product_additives')->insert([
                'product_id' => $productA->id,
                'additive_product_id' => $productB->id,
                'remark' => '本地台账' . $i,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->assertSame(5, DB::table('product_additives')->count());

        // 本地起点：2 条一对一附件，分别挂两个产品。
        $fileA = $this->insertLegacyFile($productA->id, '本地-A.pdf');
        $fileB = $this->insertLegacyFile($productB->id, '本地-B.pdf');
        $before = DB::table('product_files')->count();

        $this->migration(4)->up();
        $this->migration(5)->up();

        $this->assertSame($before, DB::table('product_files')->count(), '附件本体行数前后必须相等');
        $this->assertSame(2, DB::table('product_file_product')->count(), '应生成 2 条 link');
        $this->assertDatabaseHas('product_file_product', [
            'file_id' => $fileA, 'product_id' => $productA->id,
        ]);
        $this->assertDatabaseHas('product_file_product', [
            'file_id' => $fileB, 'product_id' => $productB->id,
        ]);
        $this->assertNotNull(
            DB::table('product_file_product')->where('file_id', $fileA)->value('created_at'),
            'pivot 时间戳应写入'
        );
        $this->assertFalse(Schema::hasTable('product_additives'), '本地 5 条台账随表直删');
    }

    public function test_现场起点无台账表迁移后附件零丢失且空与悬空只跳link不删本体(): void
    {
        // 模拟客户现场 v1.7：无 product_additives 表。
        Schema::drop('product_additives');
        $this->assertFalse(Schema::hasTable('product_additives'));

        $productA = Product::create(['name' => '现场起点产品A', 'price' => 1]);
        $productB = Product::create(['name' => '现场起点产品B', 'price' => 1]);

        $fileA = $this->insertLegacyFile($productA->id, '现场-A.pdf');
        $fileB = $this->insertLegacyFile($productB->id, '现场-B.pdf');

        // 空 product_id：跳过建 link，但本体保留。
        $nullFile = (int) DB::table('product_files')->insertGetId([
            'product_id' => null,
            'file_name' => '现场-空归属.pdf',
            'file_path' => 'product-files/0/legacy-null.pdf',
            'file_type' => 'other',
            'file_size' => 512,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 悬空 product_id（指向已不存在的 999999）：关闭外键临时插入，同样只跳 link 不删本体。
        Schema::disableForeignKeyConstraints();
        $orphanFile = (int) DB::table('product_files')->insertGetId([
            'product_id' => 999999,
            'file_name' => '现场-悬空.pdf',
            'file_path' => 'product-files/999999/legacy-orphan.pdf',
            'file_type' => 'msds',
            'file_size' => 256,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        $before = DB::table('product_files')->count();
        $this->assertSame(4, $before);

        $this->migration(4)->up();
        $this->migration(5)->up(); // 现场无表：安全跳过，不报错。

        $this->assertSame($before, DB::table('product_files')->count(), '现场附件本体一行都不能少');
        $this->assertSame(2, DB::table('product_file_product')->count(), '只迁 2 条有效一对一关系');
        $this->assertDatabaseHas('product_file_product', [
            'file_id' => $fileA, 'product_id' => $productA->id,
        ]);
        $this->assertDatabaseHas('product_file_product', [
            'file_id' => $fileB, 'product_id' => $productB->id,
        ]);
        $this->assertSame(0, DB::table('product_file_product')->where('file_id', $nullFile)->count());
        $this->assertSame(0, DB::table('product_file_product')->where('file_id', $orphanFile)->count());
        $this->assertDatabaseHas('product_files', ['id' => $nullFile]);
        $this->assertDatabaseHas('product_files', ['id' => $orphanFile]);
    }

    public function test_迁移重复执行幂等不产生重复link不报错(): void
    {
        $product = Product::create(['name' => '幂等产品', 'price' => 1]);
        $file = $this->insertLegacyFile($product->id, '幂等.pdf');

        $this->migration(4)->up();
        $this->migration(4)->up(); // 重入：hasTable + hasColumn 守卫
        $this->migration(5)->up();
        $this->migration(5)->up(); // 重入：hasTable 守卫

        $this->assertSame(1, DB::table('product_file_product')->count());
        $this->assertSame(
            $product->id,
            (int) DB::table('product_file_product')->where('file_id', $file)->value('product_id')
        );
        $this->assertFalse(Schema::hasTable('product_additives'));
        $this->assertFalse(Schema::hasColumn('product_files', 'product_id'));
    }

    public function test_回滚可逆且连退不重复加列并可再次迁移(): void
    {
        $productA = Product::create(['name' => '回滚产品A', 'price' => 1]);
        $productB = Product::create(['name' => '回滚产品B', 'price' => 1]);
        $fileA = $this->insertLegacyFile($productA->id, '回滚-A.pdf');
        $fileB = $this->insertLegacyFile($productB->id, '回滚-B.pdf');
        $before = DB::table('product_files')->count();

        $this->migration(4)->up();
        $this->migration(5)->up();
        $this->assertSame(2, DB::table('product_file_product')->count());

        // 完整连退：000005 down → 000004 down → 000003 down（migrate:rollback --step=3 顺序）。
        $this->migration(5)->down(); // 重建台账表，不含 dosage
        $this->migration(4)->down(); // 加回列 + 索引 → 按首条 link 回填 → 删中间表
        $this->migration(3)->down(); // 加回 dosage：不应重复加列

        $this->assertTrue(Schema::hasTable('product_additives'));
        $this->assertTrue(Schema::hasColumn('product_additives', 'dosage'));
        $dosageColumns = array_values(array_filter(
            Schema::getColumnListing('product_additives'),
            fn (string $column): bool => $column === 'dosage'
        ));
        $this->assertCount(1, $dosageColumns, '连退两次不得重复加 dosage 列');

        $this->assertTrue(Schema::hasColumn('product_files', 'product_id'));
        $fileIndexes = collect(Schema::getIndexes('product_files'))->pluck('name');
        $this->assertTrue($fileIndexes->contains('product_files_product_id_file_type_index'));
        $this->assertFalse(Schema::hasTable('product_file_product'));
        $this->assertSame($before, DB::table('product_files')->count(), '回滚后附件本体零丢失');
        $this->assertSame(
            $productA->id,
            (int) DB::table('product_files')->where('id', $fileA)->value('product_id')
        );
        $this->assertSame(
            $productB->id,
            (int) DB::table('product_files')->where('id', $fileB)->value('product_id')
        );

        // 重复回滚不报错。
        $this->migration(4)->down();
        $this->migration(5)->down();
        $this->assertTrue(Schema::hasColumn('product_files', 'product_id'));

        // 可再次正向迁移复原：000003 up → 000004 up → 000005 up。
        $this->migration(3)->up();
        $this->migration(4)->up();
        $this->migration(5)->up();
        $this->assertSame(2, DB::table('product_file_product')->count());
        $this->assertFalse(Schema::hasColumn('product_files', 'product_id'));
        $this->assertFalse(Schema::hasTable('product_additives'));
    }

    public function test_多对多模型契约成立且旧台账模型已移除(): void
    {
        $productA = Product::create(['name' => '契约产品A', 'price' => 1]);
        $productB = Product::create(['name' => '契约产品B', 'price' => 1]);

        $this->migration(4)->up();
        $this->migration(5)->up();

        $file = ProductFile::create([
            'file_name' => '契约.pdf',
            'file_path' => 'product-files/' . $productA->id . '/contract.pdf',
            'file_type' => 'manual',
            'file_size' => 100,
        ]);
        $file->products()->attach([$productA->id, $productB->id]);

        $this->assertInstanceOf(BelongsToMany::class, $productA->files());
        $this->assertInstanceOf(BelongsToMany::class, $file->products());
        // 一份资料挂两个产品：每个产品的 files() 各见 1 条，资料的 products() 见 2 条。
        $this->assertCount(1, $productA->files()->get());
        $this->assertCount(1, $productB->files()->get());
        $this->assertCount(2, $file->products()->get());
        $this->assertSame(2, DB::table('product_file_product')->count());

        $this->assertNotContains('product_id', (new ProductFile())->getFillable());
        $this->assertFalse(method_exists(Product::class, 'additives'));
        $this->assertFalse(method_exists(ProductFile::class, 'product'));
        $this->assertFalse(class_exists(\App\Models\ProductAdditive::class));
    }

    // ---------------------------------------------------------------------
    // T03 / R2：多对多 CRUD（每个用例先升到 v2.0 终态）
    // ---------------------------------------------------------------------

    /** T03 用例从 setUp() 的 v1.9 起点升到 v2.0 终态。 */
    private function upgradeToV2(): void
    {
        $this->migration(4)->up();
        $this->migration(5)->up();
    }

    /** 取资料当前已挂产品 id（排序后比较，避免 pivot 顺序干扰）。 */
    private function linkedProductIds(ProductFile $file): array
    {
        $ids = $file->products()->pluck('products.id')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }

    public function test_上传勾两个产品生成一本体两link且两个详情页均可见(): void
    {
        Storage::fake('public');
        $this->upgradeToV2();
        $productA = Product::create(['name' => '共享产品A', 'price' => 1]);
        $productB = Product::create(['name' => '共享产品B', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->assertSet('attachedProductIds', [$productA->id])
            ->set('attachedProductIds', [$productA->id, $productB->id])
            ->set('uploadFileType', 'manual')
            ->set('uploadFile', UploadedFile::fake()->create('共享说明.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        $this->assertSame(1, ProductFile::count(), '只写 1 条资料本体');
        $this->assertSame(2, DB::table('product_file_product')->count(), '写 2 条 link');
        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $this->assertEqualsCanonicalizing([$productA->id, $productB->id], $this->linkedProductIds($file));
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $productA->id . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        Storage::disk('public')->assertExists($file->file_path);

        $this->get(route('products.show', $productA->id))->assertOk()->assertSee('共享说明.pdf');
        $this->get(route('products.show', $productB->id))->assertOk()->assertSee('共享说明.pdf');
    }

    public function test_只勾一个产品等价一对一且路径规范不变(): void
    {
        Storage::fake('public');
        $this->upgradeToV2();
        $product = Product::create(['name' => '单勾产品', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->set('uploadFileType', 'msds')
            ->set('uploadFile', UploadedFile::fake()->create('单勾.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        $file = ProductFile::firstOrFail();
        $this->assertSame(1, DB::table('product_file_product')->count());
        $this->assertSame($product->id, (int) DB::table('product_file_product')->value('product_id'));
        $this->assertMatchesRegularExpression(
            '#^product-files/' . $product->id . '/\d{14}_[0-9a-f]{8}\.pdf$#',
            $file->file_path
        );
        Storage::disk('public')->assertExists($file->file_path);
    }

    public function test_未勾适用产品时校验失败且无本体无link无物理文件(): void
    {
        Storage::fake('public');
        $this->upgradeToV2();
        $product = Product::create(['name' => '空勾产品', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $product->id])
            ->set('attachedProductIds', [])
            ->set('uploadFile', UploadedFile::fake()->create('空勾.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasErrors(['attachedProductIds']);

        $this->assertSame(0, ProductFile::count());
        $this->assertSame(0, DB::table('product_file_product')->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_编辑适用产品只sync中间表本体与物理文件均不变(): void
    {
        Storage::fake('public');
        $this->upgradeToV2();
        $productA = Product::create(['name' => '编辑适用A', 'price' => 1]);
        $productB = Product::create(['name' => '编辑适用B', 'price' => 1]);
        $productC = Product::create(['name' => '编辑适用C', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->set('attachedProductIds', [$productA->id, $productB->id])
            ->set('uploadFile', UploadedFile::fake()->create('编辑前.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $before = $file->fresh()->attributesToArray();
        $path = $file->file_path;
        $fileHash = md5((string) Storage::disk('public')->get($path));

        $component = Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->call('editFileProducts', $file->id)
            ->assertSet('editingFileId', $file->id)
            ->set('editProductIds', [$productA->id, $productC->id])
            ->call('updateFileProducts', $file->id)
            ->assertHasNoErrors()
            ->assertSet('editingFileId', null);

        $this->assertSame(2, DB::table('product_file_product')->count());
        $this->assertEqualsCanonicalizing([$productA->id, $productC->id], $this->linkedProductIds($file->fresh()));
        $this->assertSame($before, $file->fresh()->attributesToArray(), '本体字段不得被改动');
        $this->assertSame($path, $file->fresh()->file_path);
        $this->assertSame($fileHash, md5((string) Storage::disk('public')->get($path)), '磁盘文件字节不得变化');
        $this->assertNotNull(DB::table('product_file_product')->where('file_id', $file->id)->value('updated_at'), 'pivot 时间戳须维护');
        $component->assertSee('编辑适用C');
    }

    public function test_删除资料清全部关联与物理文件且伪造fileId越权拦截(): void
    {
        Storage::fake('public');
        $this->upgradeToV2();
        $productA = Product::create(['name' => '删除归属A', 'price' => 1]);
        $productB = Product::create(['name' => '删除归属B', 'price' => 1]);
        $outsider = Product::create(['name' => '无关产品', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->set('attachedProductIds', [$productA->id, $productB->id])
            ->set('uploadFile', UploadedFile::fake()->create('待删.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $path = $file->file_path;
        $this->assertSame(2, DB::table('product_file_product')->count());

        Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->call('deleteFile', $file->id)
            ->assertHasNoErrors();

        $this->assertSame(0, ProductFile::count());
        $this->assertSame(0, DB::table('product_file_product')->count());
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_DELETE,
            'subject_type' => 'file',
            'subject_id' => $file->id,
        ]);

        // 越权：无关产品页面伪造 fileId 调三个写方法，全部未命中、零写入。
        $otherFile = ProductFile::create([
            'file_name' => '他家资料.pdf', 'file_path' => 'product-files/' . $productA->id . '/other.pdf',
            'file_type' => 'other', 'file_size' => 10,
        ]);
        $otherFile->products()->attach($productA->id);

        Livewire::test(ProductShow::class, ['id' => $outsider->id])
            ->call('deleteFile', $otherFile->id)
            ->call('editFileProducts', $otherFile->id)
            ->assertSet('editingFileId', null)
            ->set('editProductIds', [$outsider->id])
            ->call('updateFileProducts', $otherFile->id);

        $this->assertDatabaseHas('product_files', ['id' => $otherFile->id]);
        $this->assertSame(1, DB::table('product_file_product')->count());
        $this->assertSame($productA->id, (int) DB::table('product_file_product')->value('product_id'));
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('purchase_records', 0);
        $this->assertDatabaseCount('sales_records', 0);
    }

    public function test_取消某产品勾选后该产品详情页不再显示该资料(): void
    {
        Storage::fake('public');
        $this->upgradeToV2();
        $productA = Product::create(['name' => '取消勾选A', 'price' => 1]);
        $productB = Product::create(['name' => '取消勾选B', 'price' => 1]);

        Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->set('attachedProductIds', [$productA->id, $productB->id])
            ->set('uploadFile', UploadedFile::fake()->create('共享取消.pdf', 12, 'application/pdf'))
            ->call('uploadAttachment')
            ->assertHasNoErrors();

        /** @var ProductFile $file */
        $file = ProductFile::firstOrFail();
        $this->get(route('products.show', $productB->id))->assertOk()->assertSee('共享取消.pdf');

        Livewire::test(ProductShow::class, ['id' => $productA->id])
            ->call('editFileProducts', $file->id)
            ->set('editProductIds', [$productA->id])
            ->call('updateFileProducts', $file->id)
            ->assertHasNoErrors();

        $this->assertSame(1, DB::table('product_file_product')->count());
        $this->get(route('products.show', $productA->id))->assertOk()->assertSee('共享取消.pdf');
        $this->get(route('products.show', $productB->id))->assertOk()->assertDontSee('共享取消.pdf');
    }
}
