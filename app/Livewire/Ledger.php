<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use App\Support\ActivityLogger;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Ledger extends Component
{
    use ExportsCsv;

    // 支出（花费）表单
    public ?string $exp_date = null;
    public string $exp_category = PurchaseRecord::CATEGORY_RAW_MATERIAL;
    public string $exp_party = '';
    public string $exp_product = '';
    public ?string $exp_qty = null;
    public string $exp_unit = '';
    public ?string $exp_price = null;
    public ?string $exp_amount = null;
    public string $exp_remark = '';

    // 生产消耗（领料）表单
    public ?string $con_date = null;
    public ?int $con_inventory_id = null;
    public ?string $con_qty = null;
    public string $con_remark = '';

    // 日期范围筛选（作用于收入 / 支出 / 消耗）
    public string $filterFrom = '';
    public string $filterTo = '';

    public function mount(): void
    {
        $this->exp_date = now()->format('Y-m-d');
        $this->con_date = now()->format('Y-m-d');
    }

    /**
     * 登记支出：
     * - 原材料采购：需填数量/单价，自动算总额，并联动库存入库；
     * - 房租/水电/日常用品/其他：直接填金额，仅记一笔花费，不动库存。
     */
    public function addExpense(): void
    {
        $rules = [
            'exp_date' => 'required|date',
            'exp_category' => 'required|in:' . implode(',', array_keys(PurchaseRecord::$categoryLabels)),
            'exp_product' => 'required|string|max:160',
            'exp_party' => 'nullable|string|max:160',
            'exp_remark' => 'nullable|string',
        ];
        if ($this->exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $rules['exp_qty'] = 'required|numeric|min:0.0001';
            $rules['exp_unit'] = 'nullable|string|max:20';
            $rules['exp_price'] = 'required|numeric|min:0';
        } else {
            $rules['exp_amount'] = 'required|numeric|min:0.0001';
        }

        $data = $this->validate($rules);

        if ($this->exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $qty = (float) $data['exp_qty'];
            $price = (float) $data['exp_price'];
            $total = number_format($qty * $price, 2, '.', '');

            PurchaseRecord::create([
                'record_date' => $data['exp_date'],
                'category' => $this->exp_category,
                'supplier' => $data['exp_party'],
                'product_name' => $data['exp_product'],
                'qty' => $data['exp_qty'],
                'unit' => $data['exp_unit'],
                'unit_price' => $data['exp_price'],
                'total' => $total,
                'remark' => $data['exp_remark'],
            ]);

            // 库存联动（入库增加）
            $inv = Inventory::firstOrNew(['product_name' => $data['exp_product']]);
            $inv->qty = (float) $inv->qty + $qty;
            $inv->unit = $data['exp_unit'] ?: $inv->unit;
            $inv->last_updated = now();
            $inv->save();

            $msg = '已登记原材料采购（库存已更新）';
        } else {
            PurchaseRecord::create([
                'record_date' => $data['exp_date'],
                'category' => $this->exp_category,
                'supplier' => $data['exp_party'],
                'product_name' => $data['exp_product'],
                'qty' => 0,
                'unit' => null,
                'unit_price' => 0,
                'total' => number_format((float) $data['exp_amount'], 2, '.', ''),
                'remark' => $data['exp_remark'],
            ]);

            $msg = '已登记支出：' . (PurchaseRecord::$categoryLabels[$this->exp_category] ?? $this->exp_category);
        }

        $this->reset(['exp_party', 'exp_product', 'exp_qty', 'exp_unit', 'exp_price', 'exp_amount', 'exp_remark']);
        session()->flash('notify', $msg);
    }

    /**
     * 登记生产消耗（领料）：从库存中扣减原料，超库存报错；只动库存、不重复计入利润。
     */
    public function addConsumption(): void
    {
        $data = $this->validate([
            'con_date' => 'required|date',
            'con_inventory_id' => 'required|exists:inventories,id',
            'con_qty' => 'required|numeric|min:0.0001',
            'con_remark' => 'nullable|string',
        ]);

        $inv = Inventory::findOrFail($this->con_inventory_id);
        $qty = (float) $this->con_qty;
        if ($qty > (float) $inv->qty) {
            $this->addError('con_qty', '消耗数量（' . $qty . ' ' . ($inv->unit ?? '') . '）超过当前库存（' . (float) $inv->qty . ' ' . ($inv->unit ?? '') . '），无法登记');

            return;
        }

        $inv->qty = (float) $inv->qty - $qty;
        $inv->last_updated = now();
        $inv->save();

        ConsumptionRecord::create([
            'record_date' => $data['con_date'],
            'product_name' => $inv->product_name,
            'qty' => $this->con_qty,
            'unit' => $inv->unit,
            'remark' => $data['con_remark'],
        ]);

        $this->reset(['con_inventory_id', 'con_qty', 'con_remark']);
        session()->flash('notify', '已登记生产消耗（库存已扣减）');
    }

    public function deleteExpense(int $id): void
    {
        $rec = PurchaseRecord::findOrFail($id);
        // 仅原材料采购才联动库存回滚
        if ($rec->category === PurchaseRecord::CATEGORY_RAW_MATERIAL
            && $inv = Inventory::where('product_name', $rec->product_name)->first()) {
            $inv->qty = max(0, (float) $inv->qty - (float) $rec->qty);
            $inv->last_updated = now();
            $inv->save();
        }
        $label = $rec->product_name; // 删除类埋点：先取快照，后删除
        $rec->delete();

        ActivityLogger::deleted('ledger', $id, $label);
    }

    public function deleteConsumption(int $id): void
    {
        $rec = ConsumptionRecord::findOrFail($id);
        // 回滚库存（把消耗的数量加回）
        if ($inv = Inventory::where('product_name', $rec->product_name)->first()) {
            $inv->qty = (float) $inv->qty + (float) $rec->qty;
            $inv->last_updated = now();
            $inv->save();
        }
        $label = $rec->product_name; // 删除类埋点：先取快照，后删除
        $rec->delete();

        ActivityLogger::deleted('ledger', $id, $label);
    }

    /**
     * 把当前日期范围约束应用到查询（record_date 介于 from~to）。
     */
    protected function applyDateRange($query): void
    {
        if ($this->filterFrom !== '') {
            $query->where('record_date', '>=', $this->filterFrom);
        }
        if ($this->filterTo !== '') {
            $query->where('record_date', '<=', $this->filterTo);
        }
    }

    public function exportSalesCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = SalesRecord::query()->with(['customer', 'order']);
        $this->applyDateRange($query);
        $rows = $query->orderByDesc('record_date')->orderByDesc('id')->get();

        $headers = ['日期', '客户', '关联订单', '金额', '备注'];
        $data = $rows->map(fn ($r) => [
            $r->record_date,
            $r->customer->name ?? '',
            $r->order?->order_no ?? '',
            $r->amount,
            $r->remark ?? '',
        ])->all();

        ActivityLogger::exported('ledger', '导出销售收入 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('销售收入_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function exportExpenseCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = PurchaseRecord::query();
        $this->applyDateRange($query);
        $rows = $query->orderByDesc('record_date')->orderByDesc('id')->get();

        $headers = ['日期', '类别', '对象/供应商', '项目', '数量', '单位', '单价', '金额', '备注'];
        $data = $rows->map(fn ($r) => [
            $r->record_date,
            $r->categoryLabel(),
            $r->supplier ?? '',
            $r->product_name,
            $r->category === PurchaseRecord::CATEGORY_RAW_MATERIAL ? $r->qty : '',
            $r->unit ?? '',
            $r->category === PurchaseRecord::CATEGORY_RAW_MATERIAL ? $r->unit_price : '',
            $r->total,
            $r->remark ?? '',
        ])->all();

        ActivityLogger::exported('ledger', '导出支出明细 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('支出明细_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function exportConsumptionCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = ConsumptionRecord::query();
        $this->applyDateRange($query);
        $rows = $query->orderByDesc('record_date')->orderByDesc('id')->get();

        $headers = ['日期', '原料', '消耗数量', '单位', '备注'];
        $data = $rows->map(fn ($r) => [
            $r->record_date,
            $r->product_name,
            $r->qty,
            $r->unit ?? '',
            $r->remark ?? '',
        ])->all();

        ActivityLogger::exported('ledger', '导出生产消耗 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('生产消耗_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function render(): View
    {
        $salesQuery = SalesRecord::query()->with(['customer', 'order']);
        $expenseQuery = PurchaseRecord::query();
        $conQuery = ConsumptionRecord::query();
        $this->applyDateRange($salesQuery);
        $this->applyDateRange($expenseQuery);
        $this->applyDateRange($conQuery);

        $income = (float) (clone $salesQuery)->sum('amount');
        $expense = (float) (clone $expenseQuery)->sum('total');
        $profit = $income - $expense;

        // 应收账款（未结款销售订单：已发货 + 已对账），与仪表盘应收账龄口径一致
        $receivableOrders = Order::with('customer')
            ->where('type', Order::TYPE_SALE)
            ->where('status', '!=', Order::STATUS_SETTLED)
            ->orderByDesc('id')
            ->get();
        $receivableTotal = (float) $receivableOrders->sum('total_amount');
        $now = now();
        $receivableOrders = $receivableOrders->map(function ($o) use ($now) {
            $base = $o->reconcile_date ?? $o->order_date ?? $o->created_at;
            // 逾期天数：自对账/下单日起算「起算日 → 今天」为正。
            // Carbon 3 的 diffInDays 返回有符号差值，写成 $now->diffInDays($base) 会得到负数
            // （旧代码用 max(0, ...) 把负数夹成 0，等于把所有欠款天数都抹成 0）。
            // 与仪表盘应收账龄口径保持完全一致。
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

        $sales = $salesQuery->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $expenses = $expenseQuery->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $consumptions = $conQuery->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $inventories = Inventory::orderBy('product_name')->get();

        return view('livewire.ledger.index', compact(
            'income', 'expense', 'profit', 'sales', 'expenses', 'consumptions', 'inventories',
            'receivableTotal', 'receivableOrders'
        ));
    }
}
