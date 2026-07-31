<?php

namespace App\Livewire;

use App\Models\Order;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Orders extends Component
{
    use WithPagination;

    public string $search = '';
    public string $filterStatus = '';
    public string $filterType = '';

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingFilterStatus(): void { $this->resetPage(); }
    public function updatingFilterType(): void { $this->resetPage(); }

    public function delete(int $id): void
    {
        Order::findOrFail($id)->delete();
        session()->flash('notify', '已删除订单');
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
