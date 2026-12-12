<?php

namespace App\Livewire;

use App\Models\ConsumptionRecord;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class FinancialReport extends Component
{
    use ExportsCsv;

    public string $rangeMode = 'month';   // month | custom
    public ?string $yearMonth = null;     // YYYY-MM
    public ?string $from = null;
    public ?string $to = null;

    public bool $restored = false;

    public function mount(): void
    {
        $this->yearMonth = now()->format('Y-m');
        $this->applyMonth();
    }

    public function updatedRangeMode(): void
    {
        if ($this->rangeMode === 'month') {
            $this->applyMonth();
        }
    }

    /**
     * 按「年月」计算 from/to 区间（覆盖整月）。
     */
    public function applyMonth(): void
    {
        if (! $this->yearMonth) {
            $this->yearMonth = now()->format('Y-m');
        }

        // 月份输入必须先校验再解析：浏览器不支持 <input type="month"> 时会退化成自由文本，
        // 直接把 'abc' 交给 Carbon::parse 会抛 InvalidFormatException 变成 500 白屏。
        if (! preg_match('/^\d{4}-\d{2}$/', $this->yearMonth)) {
            $this->addError('yearMonth', '月份格式应为 YYYY-MM');
            $this->ensureRange();

            return;
        }

        try {
            $start = Carbon::parse($this->yearMonth . '-01')->startOfMonth();
        } catch (\Throwable $e) {
            // 形如 2026-13 这类「格式对但月份不存在」的输入
            $this->addError('yearMonth', '月份格式应为 YYYY-MM');
            $this->ensureRange();

            return;
        }

        $this->from = $start->format('Y-m-d');
        $this->to = $start->copy()->endOfMonth()->format('Y-m-d');
    }

    /**
     * 兜底：保证 from/to 始终有值，避免校验失败时 render 拿到 null 区间查出全表。
     */
    protected function ensureRange(): void
    {
        if (! $this->from) {
            $this->from = now()->startOfMonth()->format('Y-m-d');
        }
        if (! $this->to) {
            $this->to = now()->endOfMonth()->format('Y-m-d');
        }
    }

    /**
     * 自定义区间：兜底空值，并纠正「开始 > 结束」的反向区间，
     * 否则 SQL 查不到数据、报表一片空白，用户会误以为没数据。
     */
    public function applyCustom(): void
    {
        if (! $this->from) {
            $this->from = now()->startOfMonth()->format('Y-m-d');
        }
        if (! $this->to) {
            $this->to = now()->format('Y-m-d');
        }
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
    }

    protected function rangeFilter($query)
    {
        // from/to 正常由 mount()/applyCustom() 赋值；万一为 null，
        // where('record_date','>=',null) 会退化成永不命中的比较，这里直接不加区间条件。
        if ($this->from === null || $this->to === null) {
            return $query;
        }

        return $query->where('record_date', '>=', $this->from)
            ->where('record_date', '<=', $this->to);
    }

    /**
     * 导出当前区间合并报表（收入 + 支出 + 生产消耗）为 CSV。
     */
    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $incomeQuery = SalesRecord::with(['customer', 'order']);
        $expenseQuery = PurchaseRecord::query();
        $conQuery = ConsumptionRecord::query();
        $this->rangeFilter($incomeQuery);
        $this->rangeFilter($expenseQuery);
        $this->rangeFilter($conQuery);

        $rows = collect();
        $incomeQuery->orderByDesc('record_date')->get()->each(function ($r) use ($rows) {
            $rows->push(['收入', $r->record_date, $r->customer?->name ?? '', $r->order?->order_no ?? '', '', '', '', $r->amount, $r->remark ?? '']);
        });
        $expenseQuery->orderByDesc('record_date')->get()->each(function ($r) use ($rows) {
            $rows->push(['支出·' . $r->categoryLabel(), $r->record_date, $r->supplier ?? '', $r->product_name, $r->qty, $r->unit ?? '', $r->unit_price, $r->total, $r->remark ?? '']);
        });
        $conQuery->orderByDesc('record_date')->get()->each(function ($r) use ($rows) {
            $rows->push(['生产消耗', $r->record_date, '', $r->product_name, $r->qty, $r->unit ?? '', '', '', $r->remark ?? '']);
        });

        $headers = ['类型', '日期', '客户/对象', '项目', '数量', '单位', '单价', '金额', '备注'];

        return $this->csvResponse('财务报表_' . $this->from . '_' . $this->to . '.csv', $headers, $rows->all());
    }

    public function render(): View
    {
        $incomeQuery = SalesRecord::with(['customer', 'order']);
        $expenseQuery = PurchaseRecord::query();
        $conQuery = ConsumptionRecord::query();
        $this->rangeFilter($incomeQuery);
        $this->rangeFilter($expenseQuery);
        $this->rangeFilter($conQuery);

        $income = (float) (clone $incomeQuery)->sum('amount');

        // 支出按分类汇总（原材料 / 房租 / 水电 / 日常用品 / 其他）
        $expenseByCat = (clone $expenseQuery)
            ->get()
            ->groupBy('category')
            ->map(fn (Collection $g) => (float) $g->sum('total'))
            ->toArray();

        $expense = (float) array_sum($expenseByCat);
        // 利润 = 收入 − 支出（生产消耗只扣库存、不计入利润，避免与原料采购重复算成本）
        $profit = $income - $expense;

        $sales = $incomeQuery->orderByDesc('record_date')->orderByDesc('id')->get();
        $expenses = $expenseQuery->orderByDesc('record_date')->orderByDesc('id')->get();
        $consumptions = $conQuery->orderByDesc('record_date')->orderByDesc('id')->get();

        // R3：应收账款（全量未结款销售订单，不加区间过滤），账龄口径与 Ledger 逐字一致。
        $receivableOrders = Order::with('customer')
            ->where('type', Order::TYPE_SALE)
            ->where('status', '!=', Order::STATUS_SETTLED)
            ->orderByDesc('id')
            ->get();
        $receivableTotal = (float) $receivableOrders->sum('total_amount');
        $now = now();
        $receivableOrders = $receivableOrders->map(function ($o) use ($now) {
            $base = $o->reconcile_date ?? $o->order_date ?? $o->created_at;
            // 逾期天数：自对账/下单日起算「起算日 → 今天」为正（与 Ledger / Dashboard 口径一致）。
            $days = $base ? (int) round($base->diffInDays($now)) : 0;
            return [
                'id' => $o->id,
                'order_no' => $o->order_no,
                'customer_name' => $o->customer?->name ?? '—',
                'amount' => (float) $o->total_amount,
                'status' => $o->status,
                'status_label' => Order::statusLabel($o->status),
                'days' => $days,
            ];
        });

        return view('livewire.financial-report', compact(
            'income', 'expense', 'profit', 'expenseByCat', 'sales', 'expenses', 'consumptions',
            'receivableTotal', 'receivableOrders'
        ));
    }
}
