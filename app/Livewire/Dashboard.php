<?php

namespace App\Livewire;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public $analytics = [];

    public function render()
    {
        $company = CompanySetting::current();

        $modules = [
            [
                'route' => 'documents.index', 'label' => '单据生成', 'icon' => 'document-plus',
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

        // 按业务流组织的概览指标：客户 → 本月开单 → 待跟进 → 待对账
        $monthStart = now()->startOfMonth();
        $stats = [
            'customers' => Customer::count(),
            'docsThisMonth' => Document::where('created_at', '>=', $monthStart)->count(),
            'ordersPending' => Order::where('status', '!=', Order::STATUS_SETTLED)->count(),
            'pendingReconcile' => Order::where('status', Order::STATUS_SHIPPED)->count(),
            'expiringQuotations' => Document::where('type', 'quotation')
                ->whereNotNull('valid_until')
                ->where('valid_until', '>=', today())
                ->where('valid_until', '<=', today()->addDays(7))
                ->count(),
            'income' => (float) SalesRecord::sum('amount'),
            'cost' => (float) PurchaseRecord::sum('total'),
        ];
        $stats['profit'] = $stats['income'] - $stats['cost'];
        // 本月财务脉冲（经营趋势的补充）
        $stats['incomeMonth'] = (float) SalesRecord::where('record_date', '>=', $monthStart)->sum('amount');
        $stats['costMonth'] = (float) PurchaseRecord::where('record_date', '>=', $monthStart)->sum('total');
        $stats['profitMonth'] = $stats['incomeMonth'] - $stats['costMonth'];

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

        // ===== 经营分析 =====

        // ① 客户贡献度 Top5（已录入销售收入的客户，按金额汇总）
        $custAgg = SalesRecord::whereNotNull('customer_id')
            ->selectRaw('customer_id, SUM(amount) as total')
            ->groupBy('customer_id')
            ->orderByDesc('total')
            ->with('customer')
            ->get();
        $custTotal = (float) $custAgg->sum('total');
        $topCustomers = $custAgg->take(5)->map(function ($r) use ($custTotal) {
            return [
                'name' => $r->customer?->name ?? '未知客户',
                'total' => (float) $r->total,
                'pct' => $custTotal > 0 ? round((float) $r->total / $custTotal * 100, 1) : 0,
            ];
        })->values();

        // ② 产品收入 Top5（已结款销售订单明细，按产品聚合收入与营收占比）。
        // 注：刻意只统计「收入」而非「毛利」——本系统的真实成本在记账模块按采购入账核算
        // （含房租/水电等开销、且按原料采购时点计），与产品档案的标准成本不是同一口径，
        // 在此直接算「毛利%」会与记账模块对不上、且未含管理费用，易误导，故仅展示收入与占比。
        $prodAgg = OrderItem::query()
            ->whereNotNull('product_id')
            ->whereHas('order', fn ($q) => $q->where('type', Order::TYPE_SALE)->where('status', Order::STATUS_SETTLED))
            ->with('product')
            ->get()
            ->groupBy('product_id')
            ->map(function ($group) {
                return [
                    'name' => $group->first()->product?->name ?? '未知产品',
                    'revenue' => (float) $group->sum('subtotal'),
                ];
            })
            ->sortByDesc('revenue')
            ->take(5)
            ->values();
        $prodTotal = (float) $prodAgg->sum('revenue');

        // ③ 应收账龄（未结款销售订单，按下单/对账日起算分桶）
        $now = now();
        $arBuckets = [
            ['label' => '0–30天', 'amount' => 0.0],
            ['label' => '31–60天', 'amount' => 0.0],
            ['label' => '61–90天', 'amount' => 0.0],
            ['label' => '90天以上', 'amount' => 0.0],
        ];
        $arTotal = 0.0;
        Order::where('type', Order::TYPE_SALE)
            ->where('status', '!=', Order::STATUS_SETTLED)
            ->get()
            ->each(function ($o) use ($now, &$arBuckets, &$arTotal) {
                $base = $o->reconcile_date ?? $o->order_date ?? $o->created_at;
                // 账龄天数必须「起算日 → 今天」为正：Carbon 3 的 diffInDays 返回有符号差值，
                // 若写成 $now->diffInDays($base)，过去的日期会得到负数，导致所有欠款都被归入 0–30 天桶。
                // 与 Ledger 的「逾期天数」口径保持完全一致。
                $days = $base ? (int) round($base->diffInDays($now)) : 0;
                $amt = (float) $o->total_amount;
                $arTotal += $amt;
                if ($days <= 30) {
                    $arBuckets[0]['amount'] += $amt;
                } elseif ($days <= 60) {
                    $arBuckets[1]['amount'] += $amt;
                } elseif ($days <= 90) {
                    $arBuckets[2]['amount'] += $amt;
                } else {
                    $arBuckets[3]['amount'] += $amt;
                }
            });

        // ④ 库存预警（按库存升序取前 8，缺货/偏低标红）
        $inventoryWarning = \App\Models\Inventory::orderBy('qty')->limit(8)->get()->map(function ($inv) {
            $qty = (float) $inv->qty;
            $level = $qty <= 0 ? 'out' : ($qty < 10 ? 'low' : 'ok');
            return [
                'name' => $inv->product_name ?: '未命名库存',
                'qty' => $qty,
                'unit' => $inv->unit,
                'level' => $level,
            ];
        });

        $analytics = [
            'custTotal' => $custTotal,
            'topCustomers' => $topCustomers,
            'prodMargin' => $prodAgg,
            'prodTotal' => $prodTotal,
            'arBuckets' => $arBuckets,
            'arTotal' => $arTotal,
            'inventory' => $inventoryWarning,
        ];

        $this->analytics = $analytics;

        return view('livewire.dashboard', compact('company', 'modules', 'stats', 'pendingOrders', 'trend', 'analytics'));
    }
}
