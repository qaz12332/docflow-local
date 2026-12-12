<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\Settings;
use App\Models\BrandAsset;
use App\Models\CompanySetting;
use App\Models\Document;
use App\Services\BrandAssetService;
use App\Support\SealResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T03 · 品牌资产 + 本次用章 + 免责条款配置（R3 + R6 配置侧）。
 *
 * 对应架构设计 T03 验收要点 1–7：
 * 1 证照不进表头；2 Logo 优先 brand_assets；3 多章设默认/删除顶替；
 * 4 本次用章快照 + 历史印章不变；5 落盘目录被备份覆盖；
 * 6 免责默认带出/清空恢复/已有不覆盖；7 manual/msds 不可新建但历史可打印。
 */
class BrandAssetSealAndDisclaimerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 品牌资产文件写入隔离到临时盘，绝不碰真实 storage/app/public/brand。
        Storage::fake('public');
    }

    /** 建一条 id=1 的公司设置（CompanySetting::current() 约定）。 */
    private function company(array $attrs = []): CompanySetting
    {
        $setting = new CompanySetting(array_merge([
            'company_name' => '优镀表面技术有限公司',
            'brand_name'   => 'U-Plating',
            'tax_number'   => '91310000TEST000001',
            'address'      => '上海市浦东新区测试路 1 号',
            'phone'        => '021-12345678',
            'bank_name'    => '中国银行测试支行',
            'bank_account' => '1234567890123456',
        ], $attrs));
        $setting->id = 1;
        $setting->save();

        return $setting;
    }

    /** 通过服务上传一枚测试印章（物理文件落在 fake public 盘）。 */
    private function seal(string $kind, string $name, ?string $label = null): BrandAsset
    {
        return app(BrandAssetService::class)->upload(
            $kind,
            UploadedFile::fake()->image($name . '.png', 120, 120),
            $label
        );
    }

    /** 建一张最小可用单据。 */
    private function doc(string $type, array $data = [], string $docNo = 'TEST-0001'): Document
    {
        return Document::create([
            'type'      => $type,
            'doc_no'    => $docNo,
            'title'     => $type . ' ' . $docNo,
            'data'      => $data,
        ]);
    }

    // ---------------------------------------------------------------------
    // 验收 1：证照上传不进表头、不影响单据生成（打印逐字一致）
    // ---------------------------------------------------------------------
    public function test_证照上传只进brand_assets不写表头且打印逐字不变(): void
    {
        $this->company();
        $doc = $this->doc('quotation', ['items' => []]);
        $this->doc('quotation', ['items' => []], 'TEST-0002');

        $before = $this->get(route('documents.print', $doc->id))->assertOk()->getContent();
        $settingBefore = CompanySetting::find(1)->getAttributes();

        Livewire::test(Settings::class)
            ->set('assetKind', 'license_business')
            ->set('assetUpload', UploadedFile::fake()->image('business-license.png'))
            ->call('uploadAsset')
            ->assertHasNoErrors();

        $asset = BrandAsset::where('kind', 'license_business')->firstOrFail();
        $this->assertSame('license_business', $asset->kind);
        $this->assertStringStartsWith('brand/license_business/', $asset->file_path);
        $this->assertTrue(Storage::disk('public')->exists($asset->file_path), '证照文件必须落盘');

        // 表头字段逐字不变
        $this->assertSame($settingBefore, CompanySetting::find(1)->getAttributes());

        $after = $this->get(route('documents.print', $doc->id))->assertOk()->getContent();
        $this->assertSame($before, $after, '上传证照前后打印页（含表头）必须逐字一致');

        // 证照可通过 URL 在线预览（PDF 也允许）
        Livewire::test(Settings::class)
            ->set('assetKind', 'license_invoice')
            ->set('assetUpload', UploadedFile::fake()->create('invoice-info.pdf', 20, 'application/pdf'))
            ->call('uploadAsset')
            ->assertHasNoErrors();
        $this->assertTrue(BrandAsset::where('kind', 'license_invoice')->exists());

        $html = Livewire::test(Settings::class)->html();
        $this->assertStringContainsString('公司证照存放', (string) $html);
        $this->assertStringContainsString('不写入任何单据表头', (string) $html);
    }

    // ---------------------------------------------------------------------
    // 验收 2：Logo 优先 brand_assets 默认项，兼容旧 logo_path
    // ---------------------------------------------------------------------
    public function test_logo优先读brand_assets默认项并兼容旧logo_path(): void
    {
        $this->company(['logo_path' => 'brand/legacy-logo.png']);
        $doc = $this->doc('quotation', ['items' => []]);

        $html = $this->get(route('documents.print', $doc->id))->getContent();
        $this->assertStringContainsString('brand/legacy-logo.png', $html, '无 brand_assets 时应回退旧 logo_path');

        /** @var BrandAssetService $service */
        $service = app(BrandAssetService::class);
        $logo = $service->upload('logo', UploadedFile::fake()->image('new-logo.png'), '新版Logo');
        $this->assertTrue($logo->is_default, '首次上传 Logo 即默认');

        $html2 = $this->get(route('documents.print', $doc->id))->getContent();
        $this->assertStringContainsString($logo->file_path, $html2, 'brand_assets 默认 logo 应优先');
        $this->assertStringNotContainsString('brand/legacy-logo.png', $html2);

        // 设置页预览也应优先新 logo
        Livewire::test(Settings::class)
            ->assertSee($logo->file_path);
    }

    // ---------------------------------------------------------------------
    // 验收 3：多版本印章设默认 / 删除默认后同类首条在事务内顶上
    // ---------------------------------------------------------------------
    public function test_多版本印章设默认与删除默认后同类剩余首条顶上(): void
    {
        $service = app(BrandAssetService::class);
        $a = $this->seal('seal_business', 'seal-a', '章A');
        $b = $this->seal('seal_business', 'seal-b', '章B');
        $c = $this->seal('seal_business', 'seal-c', '章C');

        $this->assertTrue($a->fresh()->is_default, '首枚自动成为默认');
        $this->assertFalse($b->fresh()->is_default);
        $this->assertCount(3, $service->assets('seal_business'));

        $service->makeDefault($b->id);
        $this->assertTrue($b->fresh()->is_default);
        $this->assertFalse($a->fresh()->is_default);
        $this->assertSame(1, BrandAsset::ofKind('seal_business')->isDefault()->count(), '同类默认须互斥');

        // 删除默认章：软删 + 物理文件保留 + 同类按 sort_order,id 的首条(a)顶上
        $bPath = $b->file_path;
        $service->remove($b->id);

        $this->assertNull(BrandAsset::find($b->id), '默认章应为软删除');
        $this->assertNotNull(BrandAsset::withTrashed()->find($b->id));
        $this->assertTrue(Storage::disk('public')->exists($bPath), '软删不删物理文件');
        $this->assertTrue($a->fresh()->is_default, '同类剩余首条自动顶上');
        $this->assertFalse($c->fresh()->is_default);
        $this->assertSame(1, BrandAsset::ofKind('seal_business')->isDefault()->count(), '顶替后同类仍有且仅有一条默认');

        // 其它 kind 不受影响
        $finance = $this->seal('seal_finance', 'seal-fin');
        $this->assertTrue($finance->is_default);
    }

    public function test_设置页印章上传改名设默认删除全链路可用(): void
    {
        $component = Livewire::test(Settings::class)
            ->set('assetUpload', UploadedFile::fake()->image('business-seal.png'))
            ->call('uploadAssetFor', 'seal_business')
            ->assertHasNoErrors();
        $a = BrandAsset::where('kind', 'seal_business')->firstOrFail();
        $this->assertTrue($a->is_default);

        $component->set('assetUpload', UploadedFile::fake()->image('business-seal-2.png'))
            ->call('uploadAssetFor', 'seal_business')
            ->assertHasNoErrors();
        $b = BrandAsset::where('kind', 'seal_business')->orderByDesc('id')->firstOrFail();
        $this->assertFalse($b->is_default);

        // 改名
        $component->set('editAssetLabel.' . $b->id, '带编号版')
            ->call('saveAssetLabel', $b->id)
            ->assertHasNoErrors();
        $this->assertSame('带编号版', $b->fresh()->label);

        // 设默认（同类互斥）
        $component->call('setDefaultAsset', $b->id)->assertHasNoErrors();
        $this->assertTrue($b->fresh()->is_default);
        $this->assertFalse($a->fresh()->is_default);

        // 删除默认 → 同类首条顶上
        $component->call('removeAsset', $b->id)->assertHasNoErrors();
        $this->assertTrue($a->fresh()->is_default);
        $this->assertNull(BrandAsset::find($b->id));
    }

    // ---------------------------------------------------------------------
    // 验收 4：历史快照不变 + 本次用章（默认/改选/不加章）
    // ---------------------------------------------------------------------
    public function test_历史单据盖章回退config旧路径且不受设置变更影响(): void
    {
        $this->company();
        $legacy = $this->doc('quotation', ['items' => []]);

        $before = $this->get(route('documents.print', $legacy->id))->assertOk()->getContent();
        $this->assertStringContainsString(asset('storage/brand/seal-business.png'), $before);

        // 上传并设为默认后，历史单据盖章必须逐字不变
        $newSeal = $this->seal('seal_business', 'new-seal', '新章');
        app(BrandAssetService::class)->makeDefault($newSeal->id);

        $after = $this->get(route('documents.print', $legacy->id))->getContent();
        $this->assertSame($before, $after, '历史单据盖章不得随设置变更而改变');
        $this->assertStringContainsString('brand/seal-business.png', $after);
        $this->assertStringNotContainsString($newSeal->file_path, $after);

        // 其他类型的 config 旧路径映射
        $this->assertSame('brand/seal-finance.jpg', SealResolver::relativePath($this->doc('statement')));
        $this->assertSame('brand/seal-warehouse.png', SealResolver::relativePath($this->doc('delivery')));
        $this->assertSame('brand/seal-business.png', SealResolver::relativePath($this->doc('purchase')));

        // 显式不加章
        $none = $this->doc('quotation', ['seal' => ['mode' => 'none'], 'items' => []]);
        $this->assertNull(SealResolver::relativePath($none));
        $htmlNone = $this->get(route('documents.print', $none->id))->getContent();
        $this->assertStringNotContainsString('class="stamp"', $htmlNone);
    }

    public function test_本次用章快照固化且软删章后历史快照仍可盖章(): void
    {
        $this->company();
        $a = $this->seal('seal_business', 'seal-a', '章A');
        $b = $this->seal('seal_business', 'seal-b', '章B');
        $service = app(BrandAssetService::class);
        $service->makeDefault($b->id);

        // 新单据默认选中该类默认章
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->assertSet('sealChoice', 'id:' . $b->id)
            ->assertSee('本次用章');

        // 改选其他版本 → 快照写入所选章
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('sealChoice', 'id:' . $a->id)
            ->call('save');
        $chosen = Document::query()->orderByDesc('id')->first();
        $this->assertSame($a->id, $chosen->data['seal']['asset_id']);
        $this->assertSame($a->file_path, $chosen->data['seal']['path']);
        $this->assertStringContainsString($a->file_path, $this->get(route('documents.print', $chosen->id))->getContent());

        // 后续把默认章改回 b，已保存单据仍用 a 的快照
        $service->makeDefault($b->id);
        $this->assertStringContainsString($a->file_path, $this->get(route('documents.print', $chosen->id))->getContent());

        // 软删 a：物理文件保留，快照依旧可用
        $service->remove($a->id);
        $this->assertSame($a->file_path, SealResolver::relativePath($chosen->fresh()));
        $this->assertStringContainsString($a->file_path, $this->get(route('documents.print', $chosen->id))->getContent());

        // 显式「不加章」
        Livewire::test(DocumentForm::class, ['type' => 'quotation'])
            ->set('sealChoice', 'none')
            ->call('save');
        $noSeal = Document::query()->orderByDesc('id')->first();
        $this->assertSame(['mode' => 'none'], $noSeal->data['seal']);

        // 编辑历史单据（无快照）不应因保存而改写其盖章
        $legacy = $this->doc('delivery', ['items' => []]);
        Livewire::test(DocumentForm::class, ['type' => 'delivery', 'id' => $legacy->id])
            ->assertSet('sealChoice', 'auto')
            ->call('save');
        $this->assertArrayNotHasKey('seal', $legacy->fresh()->data, '历史单据编辑保存后仍不应产生快照');
        $this->assertSame('brand/seal-warehouse.png', SealResolver::relativePath($legacy->fresh()));
    }

    // ---------------------------------------------------------------------
    // 验收 5：落盘目录被备份 include_paths / restore_roots 覆盖
    // ---------------------------------------------------------------------
    public function test_品牌资产目录在备份与还原白名单中(): void
    {
        $this->assertArrayHasKey('public/brand', config('backup.include_paths'));
        $this->assertContains('public/brand', config('backup.restore_roots'));

        $this->company();
        $asset = $this->seal('seal_business', 'backup-seal');
        $this->assertTrue(
            str_starts_with($asset->file_path, 'brand/seal_business/'),
            '印章须落在 storage/app/public/brand/<kind>/ 子目录'
        );
    }

    // ---------------------------------------------------------------------
    // 验收 6：免责条款移入订单表单 / 默认带出 / 逐单可改 / 已有订单不覆盖
    // ---------------------------------------------------------------------
    public function test_采购免责条款在订单表单内可编辑且只影响当前订单(): void
    {
        $factory = (string) config('disclaimer.purchase');

        // 设置页不再提供免责条款配置入口
        Livewire::test(Settings::class)
            ->assertSee('公司基本信息')
            ->assertDontSee('采购订单免责条款');

        // 空库 → 新建采购单默认带出出厂模板，且表单内有可编辑的免责条款框
        Livewire::test(DocumentForm::class, ['type' => 'purchase'])
            ->assertSet('data.remark', $factory)
            ->assertSee('免责条款（可编辑）');

        // 历史 DB 自定义值仍兼容带出（字段与数据保留，仅移除设置页入口）
        $setting = $this->company(['disclaimer_purchase' => '自定义免责条款 AAA']);
        Livewire::test(DocumentForm::class, ['type' => 'purchase'])
            ->assertSet('data.remark', '自定义免责条款 AAA');

        // 订单内改动只影响当前订单
        Livewire::test(DocumentForm::class, ['type' => 'purchase'])
            ->set('data.remark', '本订单专属备注 BBB')
            ->call('save');
        $doc = Document::query()->where('type', 'purchase')->orderByDesc('id')->firstOrFail();
        $this->assertSame('本订单专属备注 BBB', $doc->data['remark']);

        $setting->disclaimer_purchase = '新模板 CCC';
        $setting->save();
        Livewire::test(DocumentForm::class, ['type' => 'purchase', 'id' => $doc->id])
            ->assertSet('data.remark', '本订单专属备注 BBB')
            ->call('save');
        $this->assertSame('本订单专属备注 BBB', $doc->fresh()->data['remark'], '已有订单备注不得被新模板覆盖');

        // 打印采购单包含该订单自己的免责条款
        $html = $this->get(route('documents.print', $doc->id))->assertOk()->getContent();
        $this->assertStringContainsString('本订单专属备注 BBB', $html);

        // DB 值清空 → 新建恢复出厂默认模板
        $setting->disclaimer_purchase = null;
        $setting->save();
        Livewire::test(DocumentForm::class, ['type' => 'purchase'])
            ->assertSet('data.remark', $factory);
    }

    // ---------------------------------------------------------------------
    // 验收 7：manual/msds 不可新建但历史单据仍可查看打印
    // ---------------------------------------------------------------------
    public function test_manual_msds不可新建但历史单据仍可查看打印(): void
    {
        $this->assertFalse(config('document_types.types.manual.enabled'));
        $this->assertFalse(config('document_types.types.msds.enabled'));

        $index = $this->get(route('documents.index'))->assertOk();
        // 新建入口卡片由 enabled=false 自动隐藏（类型筛选下拉是历史查询条件，不属于新建入口）。
        $index->assertDontSee('/documents/create/manual');
        $index->assertDontSee('/documents/create/msds');

        $this->get('/documents/create/manual')->assertNotFound();
        $this->get('/documents/create/msds')->assertNotFound();

        // 历史 manual 单据仍可查看/编辑/打印（模板与数据保留）
        $doc = $this->doc('manual', ['prod_cn' => '历史镀镍药水'], 'PDS-0001');
        $this->get(route('documents.print', $doc->id))
            ->assertOk()
            ->assertSee('历史镀镍药水');

        $msds = $this->doc('msds', ['prod_cn' => '历史安全数据表'], 'SDS-0001');
        $this->get(route('documents.print', $msds->id))
            ->assertOk()
            ->assertSee('历史安全数据表');

        $this->get(route('documents.edit', $doc->id))->assertOk();
    }

    // ---------------------------------------------------------------------
    // v1.4.0 · R2：自定义证照（custom）白名单 / PDF / 复用 label / 老路径不变
    // ---------------------------------------------------------------------
    public function test_自定义证照加入白名单且PDF可上传并复用label字段(): void
    {
        $this->assertContains('custom', BrandAsset::KINDS);
        $this->assertContains('custom', BrandAssetService::KINDS);

        $service = app(BrandAssetService::class);
        $asset = $service->upload(
            'custom',
            UploadedFile::fake()->create('eia-report.pdf', 20, 'application/pdf'),
            '  环评证书  '
        );

        $this->assertSame('custom', $asset->kind);
        $this->assertSame('环评证书', $asset->label, '自定义名称写入既有 label 列并去除首尾空白');
        $this->assertSame('环评证书', $asset->fresh()->label);
        $this->assertSame('自定义证照', $asset->kindLabel());
        $this->assertStringStartsWith('brand/custom/', $asset->file_path);
        $this->assertTrue(Storage::disk('public')->exists($asset->file_path));
        $this->assertSame([$asset->id => '环评证书'], $service->options('custom'));

        // 营业执照 / 开票资料原路径与原类型逐字不变
        $business = $service->upload('license_business', UploadedFile::fake()->image('license.png'), null);
        $invoice = $service->upload('license_invoice', UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'), null);
        $this->assertSame('license_business', $business->kind);
        $this->assertStringStartsWith('brand/license_business/', $business->file_path);
        $this->assertSame('license_invoice', $invoice->kind);
        $this->assertStringStartsWith('brand/license_invoice/', $invoice->file_path);
        $this->assertNull($invoice->label, '未命名时 label 仍为 null（原有行为不变）');
    }

    public function test_自定义证照类型名称必填且上传成功后清空(): void
    {
        Livewire::test(Settings::class)
            ->assertSee('自定义（自己命名）')
            ->assertSee('公司证照存放');

        Livewire::test(Settings::class)
            ->set('assetKind', 'custom')
            ->set('assetUpload', UploadedFile::fake()->create('hazard.pdf', 20, 'application/pdf'))
            ->call('uploadAsset')
            ->assertHasErrors('customKindLabel');
        $this->assertSame(0, BrandAsset::where('kind', 'custom')->count(), '名称为空时不得落库');

        Livewire::test(Settings::class)
            ->set('assetKind', 'custom')
            ->set('customKindLabel', '危化品许可证')
            ->set('assetUpload', UploadedFile::fake()->create('hazard.pdf', 20, 'application/pdf'))
            ->call('uploadAsset')
            ->assertHasNoErrors()
            ->assertSet('customKindLabel', '');

        $asset = BrandAsset::where('kind', 'custom')->firstOrFail();
        $this->assertSame('危化品许可证', $asset->label);
        $this->assertStringStartsWith('brand/custom/', $asset->file_path);
    }

    public function test_自定义证照列表显示命名并支持预览下载与软删保留文件(): void
    {
        $component = Livewire::test(Settings::class)
            ->set('assetKind', 'custom')
            ->set('customKindLabel', '环评证书')
            ->set('assetUpload', UploadedFile::fake()->image('eia-scan.png'))
            ->call('uploadAsset')
            ->assertHasNoErrors();

        $asset = BrandAsset::where('kind', 'custom')->firstOrFail();
        $html = (string) $component->html();
        $this->assertStringContainsString('自定义证照', $html);
        $this->assertStringContainsString('环评证书', $html);
        $this->assertStringContainsString($asset->url(), $html);
        $this->assertStringContainsString('target="_blank"', $html, '图片/PDF 预览沿用新窗口');
        $this->assertStringContainsString('download="', $html, '下载入口保留');

        $path = $asset->file_path;
        $component->call('removeAsset', $asset->id)->assertHasNoErrors();

        $this->assertNull(BrandAsset::find($asset->id));
        $this->assertNotNull(BrandAsset::withTrashed()->find($asset->id), '删除必须是软删');
        $this->assertTrue(Storage::disk('public')->exists($path), '软删保留物理文件');
        $component->assertDontSee($asset->url(), '软删后该证照不再出现在列表中');
    }

    public function test_自定义证照仍限制图片与PDF扩展名及10MB上限(): void
    {
        $service = app(BrandAssetService::class);
        $image = $service->upload('custom', UploadedFile::fake()->image('env.png'), '环境图片');
        $this->assertStringEndsWith('.png', $image->file_path);

        try {
            $service->upload(
                'custom',
                UploadedFile::fake()->create('too-big.pdf', 10241, 'application/pdf'),
                '超限'
            );
            $this->fail('超过 10MB 的自定义证照必须被拒绝');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('assetUpload', $exception->errors());
        }

        try {
            $service->upload('custom', UploadedFile::fake()->create('bad.exe', 10), '非法格式');
            $this->fail('非图片/非 PDF 的自定义证照必须被拒绝');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('assetUpload', $exception->errors());
        }
    }
}
