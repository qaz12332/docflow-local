<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Order;
use App\Support\ActivityLogger;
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
        $order = Order::with('items')->findOrFail($id);

        // 已结款订单是已入账的财务凭证，禁止直接删除（否则丢失审计轨迹、收入凭空消失）。
        // 如需作废，请先在列表点「退回」逐级撤销结款——账目会自动冲回，订单记录也保留。
        // 草稿 / 已发货 / 已对账 阶段尚未入账，可正常删除。
        if ($order->status === Order::STATUS_SETTLED) {
            session()->flash('notify', '已结款订单不可直接删除：请先点「退回」撤销结款，账目会自动冲回。');

            return;
        }

        $orderNo = $order->order_no; // 删除类埋点：先取快照，后删除
        $order->delete();

        ActivityLogger::deleted('order', $id, $orderNo);
        session()->flash('notify', '已删除订单');
    }

    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = Order::query()->with('customer');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('order_no', 'like', "%{$this->search}%")
                    ->orWhere('customer_order_no', 'like', "%{$this->search}%")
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

        ActivityLogger::exported('order', '导出订单 CSV（' . $rows->count() . ' 条）');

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
        if ($next === Order::STATUS_SHIPPED) {
            // 手动推进到「已发货」时补填出货日期（实际由送货单推进时会被送货单签发日覆盖）
            $order->delivery_date = $order->delivery_date ?? now();
        }
        if ($next === Order::STATUS_RECONCILED) {
            $order->reconcile_date = $order->reconcile_date ?? now();
        }
        if ($next === Order::STATUS_SETTLED) {
            $order->settle_date = $order->settle_date ?? now();
            // 自动入账：结款后把收入 / 采购记录写入记账模块（幂等，详见 Order::postToLedger）
            $order->postToLedger();
        }
        $order->save();

        ActivityLogger::log(ActivityLog::ACTION_UPDATE, 'order', $order->id, $order->order_no, '推进到 ' . Order::statusLabel($next));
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
        // 由「已结款」退回时，先反向冲账（删除自动入账的销售/采购记录并回减库存），保证账实一致
        if ($order->status === Order::STATUS_SETTLED) {
            $order->reverseFromLedger();
        }
        $order->status = $prev;
        // 退回时按目标状态对称清理各阶段日期：advance() 推进到某状态时写入的日期，
        // 退回到该状态之前就必须一并清空，否则会残留「草稿订单却有交货/对账日期」的脏数据，
        // 并被应收账龄按 reconcile_date 起算，得出错误的欠款天数。
        if ($prev === Order::STATUS_DRAFT) {
            $order->delivery_date = null;
        }
        if ($prev !== Order::STATUS_RECONCILED) {
            $order->reconcile_date = null;
        }
        if ($prev !== Order::STATUS_SETTLED) {
            $order->settle_date = null;
        }
        $order->save();

        ActivityLogger::log(ActivityLog::ACTION_UPDATE, 'order', $order->id, $order->order_no, '退回到 ' . Order::statusLabel($prev));
    }

    /**
     * v5.9.0：订单列表「🚚 送货」——仅销售草稿订单可生成送货单（与订单详情页共用
     * Order::createDeliveryDocument 同一创建口径）；已存在送货单时跳转已有，不重复建。
     */
    public function generateDelivery(int $id): ?\Livewire\Features\SupportRedirects\Redirector
    {
        $order = Order::with('items', 'customer')->findOrFail($id);

        if ($order->type !== Order::TYPE_SALE || $order->status !== Order::STATUS_DRAFT) {
            session()->flash('notify', '仅销售草稿订单可生成送货单');

            return null;
        }

        $existing = Document::where('type', 'delivery')->where('order_id', $order->id)->first();
        if ($existing) {
            session()->flash('notify', '该订单已生成送货单：' . $existing->doc_no);

            return redirect()->route('documents.edit', $existing->id);
        }

        $doc = $order->createDeliveryDocument();

        session()->flash('notify', '已根据订单生成送货单：' . $doc->doc_no);

        return redirect()->route('documents.edit', $doc->id);
    }

    public function render(): View
    {
        $query = Order::query()->with(['customer', 'documents']);

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('order_no', 'like', "%{$this->search}%")
                    ->orWhere('customer_order_no', 'like', "%{$this->search}%")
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
