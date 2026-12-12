<?php

/*
 * 记账页常用项目快捷按钮：种子来源 / DB 异常兜底 / 单位下拉清单
 * ----------------------------------------------------------------
 * v1.5.0 R1 起运行期真源是 quick_expense_items 表（app/Livewire/Ledger.php::quickItems() 读取）。
 * 本文件的 items 保留首次迁移种子与表空/查询异常时的兜底；键即 selectQuickItem() 的入参，
 * 顺序仅决定兜底时的按钮顺序。日常增删改请到记账页「管理常用项目」弹层操作。
 * units 仅供录入表单「可下拉 + 可手填」建议清单展示，不落库、不影响任何财务口径。
 * unit_suggestions 为 v1.6.0 新增的按项目建议单位：按 item_key 优先、category 兜底、默认「个」；
 * 只是表单预填值，用户可任意手改，不改变任何记账与库存逻辑。
 *
 * 字段契约：
 *   label         按钮显示名
 *   product       点击后自动带出的项目名（exp_product）；'' 表示需用户手动输入
 *   category      支出类别字符串：新建可选限 8 类白名单（PurchaseRecord::$creatableCategories）：
 *                 raw_material / package / equipment / rent / transport / entertainment / daily / other
 *                 utilities / supplies 仅历史展示兼容，不再作为新建可选。
 *   inventory     是否触发库存入库：仅 raw_material（化学品采购）为 true
 *   category_label 类别中文映射（对应 PurchaseRecord::$categoryLabels），仅供展示，
 *                 业务归类以 category 为准，禁止据此另造类别判断。
 *
 * 库存业务约定：桶 / 打印机 / 日常耗材归 supplies 但不进库存、不算出库。
 */

return [
    'items' => [
        'rent' => [
            'label' => '房租',
            'product' => '房租',
            'category' => 'rent',
            'inventory' => false,
            'category_label' => '房租',
        ],
        'utilities' => [
            'label' => '水电',
            'product' => '水电',
            'category' => 'utilities',
            'inventory' => false,
            'category_label' => '水电',
        ],
        'bucket' => [
            'label' => '桶',
            'product' => '桶',
            'category' => 'supplies',
            'inventory' => false,
            'category_label' => '日常用品',
        ],
        'printer' => [
            'label' => '打印机',
            'product' => '打印机',
            'category' => 'supplies',
            'inventory' => false,
            'category_label' => '日常用品',
        ],
        'supplies' => [
            'label' => '日常耗材',
            'product' => '日常耗材',
            'category' => 'supplies',
            'inventory' => false,
            'category_label' => '日常用品',
        ],
        'chemical' => [
            'label' => '化学品采购',
            'product' => '',
            'category' => 'raw_material',
            'inventory' => true,
            'category_label' => '原材料化学品',
        ],
        'other' => [
            'label' => '其他',
            'product' => '',
            'category' => 'other',
            'inventory' => false,
            'category_label' => '其他',
        ],
    ],

    // 普通支出 / 化学品采购共用单位建议清单（datalist），纯录入辅助；末两项为 v1.6.0 新增建议值。
    'units' => ['个', '台', '批', '桶', '瓶', '箱', '袋', '包', '套', '千克(kg)', '升(L)', '米', '件', '月', '公斤'],

    // v1.6.0：按项目建议单位。by_key 命中优先（房租→月、化学品采购→公斤），
    // 自定义项目按 by_category 兜底（原材料→公斤），其余一律「个」。可手填覆盖。
    'unit_suggestions' => [
        'by_key' => [
            'rent' => '月',
            'chemical' => '公斤',
        ],
        'by_category' => [
            'raw_material' => '公斤',
            'rent' => '月',
            'utilities' => '个',
            'supplies' => '个',
            'other' => '个',
            // v1.7.0 新增 5 类：仅支出分类、不入库；建议单位默认「个」，设备按「台」
            'package' => '个',
            'equipment' => '台',
            'transport' => '个',
            'entertainment' => '个',
            'daily' => '个',
        ],
        'default' => '个',
    ],
];
