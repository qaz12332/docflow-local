<?php

namespace App\Livewire;

use App\Models\CompanySetting;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function render()
    {
        $company = CompanySetting::current();

        $modules = [
            [
                'route' => 'documents.index', 'label' => '文件生成', 'icon' => 'document-plus',
                'desc' => '报价单 · 送货单 · 合同 · MSDS · 说明书', 'color' => 'from-blue-500 to-indigo-600',
            ],
            [
                'route' => 'customers.index', 'label' => '客户管理', 'icon' => 'user-group',
                'desc' => '客户档案 · 分级标签 · 往来记录', 'color' => 'from-emerald-500 to-teal-600',
            ],
            [
                'route' => 'orders.index', 'label' => '订单跟进', 'icon' => 'queue-list',
                'desc' => '发货 → 对账 → 结款 全流程追踪', 'color' => 'from-amber-500 to-orange-600',
            ],
            [
                'route' => 'ledger.index', 'label' => '记账管理', 'icon' => 'chart-pie',
                'desc' => '销售收入 · 原料采购 · 利润核算', 'color' => 'from-rose-500 to-pink-600',
            ],
            [
                'route' => 'files.index', 'label' => '文件资源', 'icon' => 'folder-open',
                'desc' => '分类存储 · 版本管理 · 检索', 'color' => 'from-violet-500 to-purple-600',
            ],
        ];

        return view('livewire.dashboard', compact('company', 'modules'));
    }
}
