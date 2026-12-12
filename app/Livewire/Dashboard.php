<?php

namespace App\Livewire;

use App\Models\CompanySetting;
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

    /**
     * 首页应收 Listing 排序：aging=账龄从久到短，amount=欠款从大到小。
     * 仅作为 Livewire UI 状态存在，不写库、不影响既有账龄/结款口径。
     */
    public string $arSort = 'aging';

    /**
     * 切换应收 Listing 排序方式（纯内存 UI 状态，零写库）。
     * 非法输入回落到默认账龄排序，避免异常值污染展示。
     */
    public function setArSort(string $sort): void
    {
        $this->arSort = in_array($sort, ['aging', 'amount'], true) ? $sort : 'aging';
    }

    public function render()
    {
        $company = CompanySetting::current();

        // v3.1.1：仅保留视图实际使用的本月财务脉冲，避免计算视图不用的历史指标。
        // profitMonth 无额外查询（两次 sum 的减法），保留以兼容既有财务口径调用。
        $monthStart = now()->startOfMonth();
        $stats = [
            'incomeMonth' => (float) SalesRecord::where('record_date', '>=', $monthStart)->sum('amount'),
            'costMonth' => (float) PurchaseRecord::where('record_date', '>=', $monthStart)->sum('total'),
        ];
        $stats['profitMonth'] = $stats['incomeMonth'] - $stats['costMonth'];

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
        // 账龄分档唯一口径：0-30 / 31-60 / 61-90 / 90+。
        // 既有 $arBuckets 与首页按客户汇总共用此闭包，避免两处阈值漂移；状态判断保持原样。
        $bucketIndex = function (int $days): int {
            if ($days <= 30) {
                return 0;
            }
            if ($days <= 60) {
                return 1;
            }
            if ($days <= 90) {
                return 2;
            }
            return 3;
        };
        $arByCustomer = [];
        Order::where('type', Order::TYPE_SALE)
            ->where('status', '!=', Order::STATUS_SETTLED)
            ->with('customer')
            ->get()
            ->each(function ($o) use ($now, &$arBuckets, &$arTotal, &$arByCustomer, $bucketIndex) {
                $base = $o->reconcile_date ?? $o->order_date ?? $o->created_at;
                // 账龄天数必须「起算日 → 今天」为正：Carbon 3 的 diffInDays 返回有符号差值，
                // 若写成 $now->diffInDays($base)，过去的日期会得到负数，导致所有欠款都被归入 0–30 天桶。
                // 与 Ledger 的「逾期天数」口径保持完全一致。
                $days = $base ? (int) round($base->diffInDays($now)) : 0;
                $amt = (float) $o->total_amount;
                $arTotal += $amt;
                $idx = $bucketIndex($days);
                $arBuckets[$idx]['amount'] += $amt;

                // 按客户汇总：金额累加、账龄取最久一笔、最近日期取最新一笔，无客户订单归入「未知客户」。
                $key = $o->customer_id ?? 0;
                if (! isset($arByCustomer[$key])) {
                    $arByCustomer[$key] = [
                        'customer_id' => $o->customer_id,
                        'name' => $o->customer?->name ?? '未知客户',
                        'amount' => 0.0,
                        'days' => 0,
                        'bucket' => $arBuckets[0]['label'],
                        'last_date' => '',
                        'last_ts' => 0,
                        'url' => $o->customer_id
                            ? route('customers.show', $o->customer_id)
                            : route('orders.edit', $o->id),
                    ];
                }
                $row = &$arByCustomer[$key];
                $row['amount'] += $amt;
                if ($days > $row['days']) {
                    $row['days'] = $days;
                    $row['bucket'] = $arBuckets[$idx]['label'];
                }
                if ($base && $base->getTimestamp() > $row['last_ts']) {
                    $row['last_ts'] = $base->getTimestamp();
                    $row['last_date'] = $base->format('Y-m-d');
                }
                unset($row);
            });

        // 首页 Listing：只留真正有欠款的客户；默认账龄久→短，可切金额大→小，均在内存完成。
        $receivables = array_values(array_filter(
            $arByCustomer,
            fn (array $row): bool => $row['amount'] > 0
        ));
        usort($receivables, function (array $a, array $b): int {
            if ($this->arSort === 'amount') {
                $cmp = $b['amount'] <=> $a['amount'];
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmp = $b['days'] <=> $a['days'];
            } else {
                $cmp = $b['days'] <=> $a['days'];
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmp = $b['amount'] <=> $a['amount'];
            }
            return $cmp !== 0 ? $cmp : strcmp($a['name'], $b['name']);
        });
        $arTodoCount = count($receivables);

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
            'receivables' => $receivables,
            'arTodoCount' => $arTodoCount,
            'inventory' => $inventoryWarning,
        ];

        $this->analytics = $analytics;

        return view('livewire.dashboard', compact(
            'company', 'stats', 'trend', 'analytics', 'receivables', 'arTodoCount'
        ));
    }
}
