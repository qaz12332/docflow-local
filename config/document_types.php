<?php

/*
 * 文件类型注册表
 * ----------------------------------------------------------------
 * 新增文件类型：在此数组追加一项，并提供对应的打印模板（resources/views/print/<type>.blade.php）
 * 与表单局部（resources/views/livewire/documents/forms/<type>.blade.php）即可，无需改其他代码。
 *
 * stamp 取值：business（业务专用章） / finance（财务专用章） / warehouse（仓库专用章） / none
 */

return [
    'stamps' => [
        'business'  => 'brand/seal-business.png',
        'finance'   => 'brand/seal-finance.jpg',
        'warehouse' => 'brand/seal-warehouse.png',
    ],

    'types' => [
        // —— 本轮已实现 ——
        'quotation' => [
            'label'       => '报价单',
            'icon'        => 'document-text',
            'stamp'       => 'business',
            'prefix'      => 'Q',
            'enabled'     => true,
            'print_view'  => 'print.quotation',
            'form_view'   => 'livewire.documents.forms.quotation',
            'description' => '向客户报价：产品明细、数量单价、合计金额、有效期与付款方式。',
        ],
        'delivery' => [
            'label'       => '送货单',
            'icon'        => 'truck',
            'stamp'       => 'warehouse',
            'prefix'      => 'S',
            'enabled'     => true,
            'print_view'  => 'print.delivery',
            'form_view'   => 'livewire.documents.forms.delivery',
            'description' => '随货同行：收货信息、交付明细、签收栏，加盖仓库专用章。',
        ],
        'contract' => [
            'label'       => '销售合同',
            'icon'        => 'document-check',
            'stamp'       => 'business',
            'prefix'      => 'H',
            'enabled'     => true,
            'print_view'  => 'print.contract',
            'form_view'   => 'livewire.documents.forms.contract',
            'description' => '标准销售合同：标的明细、交货与付款条款、双方签字栏。',
        ],

        // —— 本轮新增（套用真实模板版式）——
        'statement' => [
            'label'       => '对账单',
            'icon'        => 'chart-bar',
            'stamp'       => 'finance',
            'prefix'      => 'YD',
            'enabled'     => true,
            'print_view'  => 'print.statement',
            'form_view'   => 'livewire.documents.forms.statement',
            'description' => '账期明细、结算汇总与未结余额，加盖财务专用章。',
        ],
        'manual' => [
            'label'       => '产品操作说明书',
            'icon'        => 'book-open',
            'stamp'       => 'none',
            'prefix'      => 'PDS',
            'enabled'     => false,
            'print_view'  => 'print.manual',
            'form_view'   => 'livewire.documents.forms.manual',
            'description' => '产品数据表 / 操作说明书：简介、药液组成与操作条件、设备、建浴、维护、包装与储运。',
        ],
        'msds' => [
            'label'       => '产品 SDS',
            'icon'        => 'beaker',
            'stamp'       => 'none',
            'prefix'      => 'SDS',
            'enabled'     => false,
            'print_view'  => 'print.msds',
            'form_view'   => 'livewire.documents.forms.msds',
            'description' => '标准 GHS 16 项安全数据表（化学品标识、成分、急救、消防等）。',
        ],
        'return' => [
            'label'       => '退货单',
            'icon'        => 'arrow-uturn-left',
            'stamp'       => 'business',
            'prefix'      => 'R',
            'enabled'     => false,
            'print_view'  => 'print.return',
            'form_view'   => 'livewire.documents.forms.return',
            'description' => '客户退货登记与原因说明。',
        ],
        'purchase' => [
            'label'       => '采购订单',
            'icon'        => 'shopping-cart',
            'stamp'       => 'business',
            'prefix'      => 'PO',
            'enabled'     => true,
            'print_view'  => 'print.purchase',
            'form_view'   => 'livewire.documents.forms.purchase',
            'description' => '向供应商采购：品名、数量、交期与付款条件，加盖业务专用章。',
        ],
    ],
];
