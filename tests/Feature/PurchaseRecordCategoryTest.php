<?php

namespace Tests\Feature;

use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v1.7.0 T01：类别体系底座守卫 —— 双映射分离 + 命脉 code 不变 + 旧值兼容显示。
 *
 * 契约（架构 §3.3 / §10）：
 * - $categoryLabels       10 键（8 新 + 2 旧兼容）：展示 / 导出 / 支出卡分类名；
 * - $creatableCategories  8 键：新建下拉与校验，旧 code 绝不漏出；
 * - raw_material code 恒为 'raw_material'，仅显示名改为「原材料化学品」；
 * - 5 个新类不带默认入库标记（rawMaterial() scope 只认命脉 code）；v5.8.0 起是否入库由 affects_inventory 决定。
 */
class PurchaseRecordCategoryTest extends TestCase
{
    use RefreshDatabase;

    /** 10 个常量值逐项断言：5 个原值不动 + 5 个新值准确。 */
    public function test_十个类别常量值全部正确且命脉code恒为raw_material(): void
    {
        $this->assertSame('raw_material', PurchaseRecord::CATEGORY_RAW_MATERIAL);
        $this->assertSame('rent', PurchaseRecord::CATEGORY_RENT);
        $this->assertSame('utilities', PurchaseRecord::CATEGORY_UTILITIES);
        $this->assertSame('supplies', PurchaseRecord::CATEGORY_SUPPLIES);
        $this->assertSame('other', PurchaseRecord::CATEGORY_OTHER);
        $this->assertSame('package', PurchaseRecord::CATEGORY_PACKAGE);
        $this->assertSame('equipment', PurchaseRecord::CATEGORY_EQUIPMENT);
        $this->assertSame('transport', PurchaseRecord::CATEGORY_TRANSPORT);
        $this->assertSame('entertainment', PurchaseRecord::CATEGORY_ENTERTAINMENT);
        $this->assertSame('daily', PurchaseRecord::CATEGORY_DAILY);
    }

    /** 展示映射恰为 10 键（8 新 + 2 旧兼容），顺序与文案逐项锁定。 */
    public function test_展示映射为八新加两旧共十键(): void
    {
        $expected = [
            'raw_material' => '原材料化学品',
            'package' => '原材料包装品',
            'equipment' => '设备',
            'rent' => '房租',
            'transport' => '交通',
            'entertainment' => '餐饮娱乐',
            'daily' => '日常',
            'other' => '其他',
            'utilities' => '水电',
            'supplies' => '日常用品',
        ];

        $this->assertSame($expected, PurchaseRecord::$categoryLabels);
        $this->assertCount(10, PurchaseRecord::$categoryLabels);
    }

    /** 新建白名单恰为 8 键，且不含 utilities/supplies 两个旧 code。 */
    public function test_新建白名单为八键且不含旧类别(): void
    {
        $expected = [
            'raw_material' => '原材料化学品',
            'package' => '原材料包装品',
            'equipment' => '设备',
            'rent' => '房租',
            'transport' => '交通',
            'entertainment' => '餐饮娱乐',
            'daily' => '日常',
            'other' => '其他',
        ];

        $this->assertSame($expected, PurchaseRecord::$creatableCategories);
        $this->assertCount(8, PurchaseRecord::$creatableCategories);
        $this->assertArrayNotHasKey(PurchaseRecord::CATEGORY_UTILITIES, PurchaseRecord::$creatableCategories);
        $this->assertArrayNotHasKey(PurchaseRecord::CATEGORY_SUPPLIES, PurchaseRecord::$creatableCategories);
    }

    /** 双映射一致性：白名单每一项都在展示映射里且文案相同；旧类只在展示映射。 */
    public function test_双映射前八键一致且旧类别只在展示映射(): void
    {
        foreach (PurchaseRecord::$creatableCategories as $code => $label) {
            $this->assertArrayHasKey($code, PurchaseRecord::$categoryLabels);
            $this->assertSame($label, PurchaseRecord::$categoryLabels[$code]);
        }

        $this->assertArrayHasKey(PurchaseRecord::CATEGORY_UTILITIES, PurchaseRecord::$categoryLabels);
        $this->assertArrayHasKey(PurchaseRecord::CATEGORY_SUPPLIES, PurchaseRecord::$categoryLabels);
    }

    /** 旧记录展示原名、原料显示新名、未知 code 回落原值：categoryLabel() 逻辑不变。 */
    public function test_历史旧类别与原材料化学品显示及未知code回落(): void
    {
        $cases = [
            PurchaseRecord::CATEGORY_RAW_MATERIAL => '原材料化学品',
            PurchaseRecord::CATEGORY_PACKAGE => '原材料包装品',
            PurchaseRecord::CATEGORY_EQUIPMENT => '设备',
            PurchaseRecord::CATEGORY_RENT => '房租',
            PurchaseRecord::CATEGORY_TRANSPORT => '交通',
            PurchaseRecord::CATEGORY_ENTERTAINMENT => '餐饮娱乐',
            PurchaseRecord::CATEGORY_DAILY => '日常',
            PurchaseRecord::CATEGORY_OTHER => '其他',
            PurchaseRecord::CATEGORY_UTILITIES => '水电',
            PurchaseRecord::CATEGORY_SUPPLIES => '日常用品',
            'unknown_code' => 'unknown_code',
        ];

        foreach ($cases as $code => $label) {
            $record = new PurchaseRecord(['category' => $code]);
            $this->assertSame($label, $record->categoryLabel(), "类别 {$code} 的展示名不正确");
        }
    }

    /** 5 个新类默认不进入 rawMaterial() 库存 scope（该 scope 只认命脉 code）；v5.8.0 起是否入库由 affects_inventory 决定。 */
    public function test_五个新类不进入原料库存scope(): void
    {
        foreach (array_keys(PurchaseRecord::$creatableCategories) as $code) {
            PurchaseRecord::create([
                'record_date' => '2026-12-12',
                'category' => $code,
                'product_name' => '测试品-' . $code,
                'qty' => 2,
                'unit' => 'kg',
                'unit_price' => 3,
                'total' => 6,
            ]);
        }

        $rawRows = PurchaseRecord::query()->rawMaterial()->get();

        $this->assertCount(1, $rawRows);
        $this->assertSame(PurchaseRecord::CATEGORY_RAW_MATERIAL, $rawRows->first()->category);
        $this->assertSame('测试品-raw_material', $rawRows->first()->product_name);
    }

    /** T01 配置守卫：7 个种子键与 units 清单不动；by_category 补 5 新键且旧键保留。 */
    public function test_快捷项目配置种子键与单位清单未被改动(): void
    {
        $items = config('ledger_quick_items.items');
        $this->assertSame(
            ['rent', 'utilities', 'bucket', 'printer', 'supplies', 'chemical', 'other'],
            array_keys($items)
        );
        $this->assertSame('raw_material', $items['chemical']['category']);
        $this->assertTrue($items['chemical']['inventory']);
        $this->assertSame('原材料化学品', $items['chemical']['category_label']);

        $this->assertSame(
            ['个', '台', '批', '桶', '瓶', '箱', '袋', '包', '套', '千克(kg)', '升(L)', '米', '件', '月', '公斤'],
            config('ledger_quick_items.units')
        );

        $byCategory = config('ledger_quick_items.unit_suggestions.by_category');
        $this->assertSame('公斤', $byCategory['raw_material']);
        $this->assertSame('月', $byCategory['rent']);
        $this->assertSame('个', $byCategory['utilities']);
        $this->assertSame('个', $byCategory['supplies']);
        $this->assertSame('个', $byCategory['other']);
        foreach (['package', 'equipment', 'transport', 'entertainment', 'daily'] as $code) {
            $this->assertArrayHasKey($code, $byCategory, "by_category 缺少新类别 {$code}");
        }
        $this->assertSame('台', $byCategory['equipment']);
    }
}
