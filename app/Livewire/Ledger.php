<?php

namespace App\Livewire;

class Ledger extends ModulePlaceholder
{
    public function mount(): void
    {
        $this->title = '记账管理';
        $this->icon = 'chart-pie';
        $this->description = '记录销售收入并按月/季度汇总报表，跟踪原材料采购与库存变动，进行简易利润核算（收入 - 成本）。';
    }
}
