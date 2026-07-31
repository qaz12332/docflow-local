<?php

namespace App\Livewire;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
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
                'desc' => '报价单 · 送货单 · 合同 · MSDS · 说明书 · 对账单 · 采购订单', 'color' => 'from-blue-500 to-indigo-600',
            ],
            [
                'route' => 'customers.index', 'label' => '客户管理', 'icon' => 'user-group',
                'desc' => '客户档案 · 分类分级 · 往来记录', 'color' => 'from-emerald-500 to-teal-600',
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
                'desc' => '分类存储 · 关键词检索 · 预览', 'color' => 'from-violet-500 to-purple-600',
            ],
        ];

        $stats = [
            'customers' => Customer::count(),
            'orders' => Order::count(),
            'ordersPending' => Order::where('status', '!=', Order::STATUS_SETTLED)->count(),
            'documents' => Document::count(),
            'income' => (float) SalesRecord::sum('amount'),
            'cost' => (float) PurchaseRecord::sum('total'),
        ];
        $stats['profit'] = $stats['income'] - $stats['cost'];

        $pendingOrders = Order::with('customer')
            ->where('status', '!=', Order::STATUS_SETTLED)
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        // 近 6 个月经营趋势（收入 / 成本 / 毛利）
        $labels = [];
        $incomeSeries = [];
        $costSeries = [];
        $profitSeries = [];
        for ($i = 5; $i >= 0; $i--) {
            $d = now()->subMonths($i);
            $labels[] = $d->format('n月');
            $inc = (float) SalesRecord::whereYear('record_date', $d->year)->whereMonth('record_date', $d->month)->sum('amount');
            $cst = (float) PurchaseRecord::whereYear('record_date', $d->year)->whereMonth('record_date', $d->month)->sum('total');
            $incomeSeries[] = $inc;
            $costSeries[] = $cst;
            $profitSeries[] = $inc - $cst;
        }

        $allVals = array_merge($incomeSeries, $costSeries, $profitSeries);
        $min = min($allVals) ?: 0;
        $max = max($allVals) ?: 0;
        if ($max == $min) { $max = $min + 1; }

        $w = 320; $h = 96; $pad = 8;
        $pts = function (array $series) use ($w, $h, $pad, $min, $max) {
            $n = count($series);
            $stepX = $n > 1 ? ($w - 2 * $pad) / ($n - 1) : 0;
            $out = [];
            foreach ($series as $i => $v) {
                $x = $pad + $i * $stepX;
                $y = $pad + ($h - 2 * $pad) * (1 - ($v - $min) / ($max - $min));
                $out[] = round($x, 1) . ',' . round($y, 1);
            }
            return $out;
        };

        $trend = [
            'labels' => $labels,
            'income' => $pts($incomeSeries),
            'cost'   => $pts($costSeries),
            'profit' => $pts($profitSeries),
            'lastProfit' => end($profitSeries),
        ];

        return view('livewire.dashboard', compact('company', 'modules', 'stats', 'pendingOrders', 'trend'));
    }
}
