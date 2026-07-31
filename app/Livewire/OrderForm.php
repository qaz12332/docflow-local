<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class OrderForm extends Component
{
    public ?int $orderId = null;

    public string $order_no = '';
    public ?int $customer_id = null;
    public string $type = Order::TYPE_SALE;
    public string $status = Order::STATUS_DRAFT;
    public ?string $order_date = null;
    public ?string $delivery_date = null;
    public string $remark = '';

    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    public string $total_amount_display = '0.00';

    public function mount(?int $id = null): void
    {
        if ($id) {
            $order = Order::with('items')->findOrFail($id);
            $this->orderId = $order->id;
            $this->order_no = $order->order_no;
            $this->customer_id = $order->customer_id;
            $this->type = $order->type;
            $this->status = $order->status;
            $this->order_date = $order->order_date?->format('Y-m-d');
            $this->delivery_date = $order->delivery_date?->format('Y-m-d');
            $this->remark = $order->remark ?? '';
            $this->items = $order->items->map(fn ($it) => [
                'product_name' => $it->product_name,
                'spec' => $it->spec,
                'qty' => $it->qty,
                'unit' => $it->unit,
                'unit_price' => $it->unit_price,
                'subtotal' => $it->subtotal,
                'remark' => $it->remark,
            ])->toArray();
            $this->recalcTotal();
        } else {
            $this->order_date = now()->format('Y-m-d');
            $this->items = [$this->blankItem()];
            $this->recalcTotal();
        }
    }

    protected function blankItem(): array
    {
        return ['product_name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'unit_price' => '', 'subtotal' => '0.00', 'remark' => ''];
    }

    public function addItem(): void
    {
        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->recalcTotal();
    }

    public function updatedItems($value, string $key): void
    {
        // $key like "2.qty"
        if (! str_contains($key, '.')) {
            return;
        }
        [$i, $field] = explode('.', $key);
        if (! isset($this->items[$i])) {
            return;
        }
        if (in_array($field, ['qty', 'unit_price'], true)) {
            $qty = is_numeric($this->items[$i]['qty'] ?? 0) ? (float) $this->items[$i]['qty'] : 0;
            $price = is_numeric($this->items[$i]['unit_price'] ?? 0) ? (float) $this->items[$i]['unit_price'] : 0;
            $this->items[$i]['subtotal'] = number_format($qty * $price, 2, '.', '');
            $this->recalcTotal();
        }
    }

    protected function recalcTotal(): void
    {
        $t = 0;
        foreach ($this->items as $it) {
            $t += is_numeric($it['subtotal'] ?? 0) ? (float) $it['subtotal'] : 0;
        }
        $this->total_amount_display = number_format($t, 2, '.', '');
    }

    public function save(): Redirector
    {
        // 重新核算
        foreach ($this->items as $i => $it) {
            $qty = is_numeric($it['qty'] ?? 0) ? (float) $it['qty'] : 0;
            $price = is_numeric($it['unit_price'] ?? 0) ? (float) $it['unit_price'] : 0;
            $this->items[$i]['subtotal'] = number_format($qty * $price, 2, '.', '');
        }
        $total = 0;
        foreach ($this->items as $it) {
            $total += (float) ($it['subtotal'] ?? 0);
        }

        $validated = $this->validate([
            'order_no' => 'nullable|string|max:60',
            'customer_id' => 'nullable|exists:customers,id',
            'type' => 'required|in:sale,purchase',
            'status' => 'required|in:draft,shipped,reconciled,settled',
            'order_date' => 'nullable|date',
            'delivery_date' => 'nullable|date',
            'remark' => 'nullable|string',
        ]);

        $orderNo = $this->order_no ?: $this->generateOrderNo();

        $attrs = array_merge($validated, [
            'order_no' => $orderNo,
            'total_amount' => number_format($total, 2, '.', ''),
        ]);

        if ($this->orderId) {
            $order = Order::findOrFail($this->orderId);
            $order->update($attrs);
        } else {
            $order = Order::create($attrs);
        }

        // 同步明细
        $order->items()->delete();
        foreach ($this->items as $it) {
            if (($it['product_name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $order->items()->create([
                'product_name' => $it['product_name'] ?? '',
                'spec' => $it['spec'] ?? null,
                'qty' => is_numeric($it['qty'] ?? 0) ? $it['qty'] : 0,
                'unit' => $it['unit'] ?? null,
                'unit_price' => is_numeric($it['unit_price'] ?? 0) ? $it['unit_price'] : 0,
                'subtotal' => $it['subtotal'] ?? 0,
                'remark' => $it['remark'] ?? null,
            ]);
        }

        session()->flash('notify', '已保存订单 ' . $orderNo);

        return redirect()->route('orders.index');
    }

    protected function generateOrderNo(): string
    {
        $prefix = $this->type === Order::TYPE_PURCHASE ? 'CG' : 'XS';
        $year = now()->year;
        $count = Order::where('type', $this->type)
            ->whereYear('created_at', $year)
            ->count() + 1;

        return sprintf('%s-%d-%04d', $prefix, $year, $count);
    }

    public function render(): View
    {
        $customers = Customer::orderBy('name')->get();
        $documents = $this->orderId
            ? Document::where('order_id', $this->orderId)->orderByDesc('id')->get()
            : collect();

        return view('livewire.orders.form', compact('customers', 'documents'));
    }
}
