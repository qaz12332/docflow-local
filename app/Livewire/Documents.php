<?php

namespace App\Livewire;

class Documents extends ModulePlaceholder
{
    public function mount(): void
    {
        $this->title = '文件生成';
        $this->icon = 'document-plus';
        $this->description = '自动生成报价单、对账单、送货单、销售合同、产品操作说明书、MSDS 等，支持统一表头模板、自定义字段与一键 PDF 导出。';
    }
}
