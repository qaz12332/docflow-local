<?php

namespace App\Livewire;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Orders extends Component
{
    use WithPagination;
    use ExportsCsv;

    public string $search = '';
    public string $filterStatus = '';
    public string $filterType = '';
    public string $filterFrom = '';
    public string $filterTo = '';

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingFilterStatus(): void { $this->resetPage(); }
    public function updatingFilterType(): void { $this->resetPage(); }
    public function updatingFilterFrom(): void { $this->resetPage(); }
    public function updatingFilterTo(): void { $this->resetPage(); }

    public function delete(int $id): void
    {
        Order::findOrFail($id)->delete();
        session()->flash('notify', '已删除订单');
    }

    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = Order::query()->with('customer');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('order_no', 'like', "%{$this->search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$this->search}%"));
            });
        }
        if ($this->filterStatus !== '') {
            $query->where('status', $this->filterStatus);
        }
        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }
        if ($this->filterFrom !== '') {
            $query->where('order_date', '>=', $this->filterFrom);
        }
        if ($this->filterTo !== '') {
            $query->where('order_date', '<=', $this->filterTo);
        }

        $rows = $query->orderByDesc('id')->get();
        $headers = ['订单号', '类型', '客户', '状态', '下单日期', '交货日期', '对账日期', '结款日期', '金额', '备注'];
        $data = $rows->map(fn ($o) => [
            $o->order_no,
            $o->type === Order::TYPE_PURCHASE ? '采购' : '销售',
            $o->customer->name ?? '',
            Order::statusLabel($o->status),
            $o->order_date?->format('Y-m-d') ?? '',
            $o->delivery_date?->format('Y-m-d') ?? '',
            $o->reconcile_date?->format('Y-m-d') ?? '',
            $o->settle_date?->format('Y-m-d') ?? '',
            $o->total_amount,
            $o->remark ?? '',
        ])->all();

        return $this->csvResponse('订单_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function advance(int $id): void
    {
        $order = Order::findOrFail($id);
        $flow = [Order::STATUS_DRAFT, Order::STATUS_SHIPPED, Order::STATUS_RECONCILED, Order::STATUS_SETTLED];
        $idx = array_search($order->status, $flow);
        if ($idx === false || $idx >= count($flow) - 1) {
            return;
        }
        $next = $flow[$idx + 1];
        $order->status = $next;
        if ($next === Order::STATUS_RECONCILED) {
            $order->reconcile_date = $order->reconcile_date ?? now();
        }
        if ($next === Order::STATUS_SETTLED) {
            $order->settle_date = $order->settle_date ?? now();
            if ($order->type === Order::TYPE_SALE) {
                // 自动入账：销售订单结款后生成销售收入记录（按 order_id 去重，避免重复）
                SalesRecord::firstOrCreate(
                    ['order_id' => $order->id],
                    [
                        'record_date' => $order->settle_date,
                        'customer_id' => $order->customer_id,
                        'amount'       => $order->total_amount,
                        'remark'       => '订单 ' . $order->order_no . ' 结款自动入账',
                    ]
                );
            } elseif ($order->type === Order::TYPE_PURCHASE) {
                // 自动入账：采购订单结款后按明细行逐行生成采购记录（按 order_item_id 去重），并联动库存入库
                $supplier = $order->customer?->name ?? '';
                foreach ($order->items as $item) {
                    $rec = PurchaseRecord::firstOrCreate(
                        ['order_item_id' => $item->id],
                        [
                            'order_id'     => $order->id,
                            'record_date'  => $order->settle_date,
                            'supplier'     => $supplier,
                            'product_name' => $item->product_name,
                            'qty'          => $item->qty,
                            'unit'         => $item->unit,
                            'unit_price'   => $item->unit_price,
                            'total'        => $item->subtotal,
                            'remark'       => '采购订单 ' . $order->order_no . ' 结款自动入账',
                        ]
                    );
                    // 仅当采购记录为本次新建时才入库，避免「撤销结款→重新结款」重复累加库存
                    if ($rec->wasRecentlyCreated) {
                        $inv = Inventory::firstOrNew(['product_name' => $item->product_name]);
                        $inv->qty = (float) $inv->qty + (float) $item->qty;
                        $inv->unit = $item->unit ?: $inv->unit;
                        $inv->last_updated = now();
                        $inv->save();
                    }
                }
            }
        }
        $order->save();
    }

    public function revoke(int $id): void
    {
        $order = Order::findOrFail($id);
        $flow = [Order::STATUS_DRAFT, Order::STATUS_SHIPPED, Order::STATUS_RECONCILED, Order::STATUS_SETTLED];
        $idx = array_search($order->status, $flow);
        if ($idx === false || $idx <= 0) {
            return;
        }
        $prev = $flow[$idx - 1];
        $order->status = $prev;
        if ($prev !== Order::STATUS_RECONCILED) {
            $order->reconcile_date = null;
        }
        if ($prev !== Order::STATUS_SETTLED) {
            $order->settle_date = null;
        }
        $order->save();
    }

    public function render(): View
    {
        $query = Order::query()->with('customer');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('order_no', 'like', "%{$this->search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$this->search}%"));
            });
        }
        if ($this->filterStatus !== '') {
            $query->where('status', $this->filterStatus);
        }
        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }
        if ($this->filterFrom !== '') {
            $query->where('order_date', '>=', $this->filterFrom);
        }
        if ($this->filterTo !== '') {
            $query->where('order_date', '<=', $this->filterTo);
        }

        $orders = $query->orderByDesc('id')->paginate(15);

        $stats = [
            'draft' => Order::where('status', Order::STATUS_DRAFT)->count(),
            'shipped' => Order::where('status', Order::STATUS_SHIPPED)->count(),
            'reconciled' => Order::where('status', Order::STATUS_RECONCILED)->count(),
            'settled' => Order::where('status', Order::STATUS_SETTLED)->count(),
        ];

        $statuses = [Order::STATUS_DRAFT, Order::STATUS_SHIPPED, Order::STATUS_RECONCILED, Order::STATUS_SETTLED];

        return view('livewire.orders.index', compact('orders', 'stats', 'statuses'));
    }
}
