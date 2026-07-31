<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Ledger extends Component
{
    // 销售收入表单
    public ?string $sale_date = null;
    public ?int $sale_customer_id = null;
    public ?int $sale_order_id = null;
    public ?string $sale_amount = null;
    public string $sale_remark = '';

    // 原料采购表单
    public ?string $pur_date = null;
    public string $pur_supplier = '';
    public string $pur_product = '';
    public ?string $pur_qty = null;
    public string $pur_unit = '';
    public ?string $pur_price = null;
    public string $pur_remark = '';

    public function mount(): void
    {
        $this->sale_date = now()->format('Y-m-d');
        $this->pur_date = now()->format('Y-m-d');
    }

    public function addSale(): void
    {
        $data = $this->validate([
            'sale_date' => 'required|date',
            'sale_customer_id' => 'nullable|exists:customers,id',
            'sale_order_id' => 'nullable|exists:orders,id',
            'sale_amount' => 'required|numeric|min:0',
            'sale_remark' => 'nullable|string',
        ]);

        SalesRecord::create([
            'record_date' => $data['sale_date'],
            'customer_id' => $data['sale_customer_id'],
            'order_id' => $data['sale_order_id'],
            'amount' => $data['sale_amount'],
            'remark' => $data['sale_remark'],
        ]);

        $this->reset(['sale_customer_id', 'sale_order_id', 'sale_amount', 'sale_remark']);
        session()->flash('notify', '已登记销售收入');
    }

    public function addPurchase(): void
    {
        $data = $this->validate([
            'pur_date' => 'required|date',
            'pur_supplier' => 'nullable|string|max:160',
            'pur_product' => 'required|string|max:160',
            'pur_qty' => 'required|numeric|min:0',
            'pur_unit' => 'nullable|string|max:20',
            'pur_price' => 'required|numeric|min:0',
            'pur_remark' => 'nullable|string',
        ]);

        $qty = (float) $data['pur_qty'];
        $price = (float) $data['pur_price'];
        $total = number_format($qty * $price, 2, '.', '');

        PurchaseRecord::create([
            'record_date' => $data['pur_date'],
            'supplier' => $data['pur_supplier'],
            'product_name' => $data['pur_product'],
            'qty' => $data['pur_qty'],
            'unit' => $data['pur_unit'],
            'unit_price' => $data['pur_price'],
            'total' => $total,
            'remark' => $data['pur_remark'],
        ]);

        // 库存联动（入库增加）
        $inv = Inventory::firstOrNew(['product_name' => $data['pur_product']]);
        $inv->qty = (float) $inv->qty + $qty;
        $inv->unit = $data['pur_unit'] ?: $inv->unit;
        $inv->last_updated = now();
        $inv->save();

        $this->reset(['pur_supplier', 'pur_product', 'pur_qty', 'pur_unit', 'pur_price', 'pur_remark']);
        session()->flash('notify', '已登记原料采购（库存已更新）');
    }

    public function deleteSale(int $id): void
    {
        SalesRecord::findOrFail($id)->delete();
    }

    public function deletePurchase(int $id): void
    {
        $rec = PurchaseRecord::findOrFail($id);
        // 库存回滚
        if ($inv = Inventory::where('product_name', $rec->product_name)->first()) {
            $inv->qty = max(0, (float) $inv->qty - (float) $rec->qty);
            $inv->last_updated = now();
            $inv->save();
        }
        $rec->delete();
    }

    public function render(): View
    {
        $income = (float) SalesRecord::sum('amount');
        $cost = (float) PurchaseRecord::sum('total');
        $profit = $income - $cost;

        $sales = SalesRecord::with(['customer', 'order'])->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $purchases = PurchaseRecord::orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $inventories = Inventory::orderBy('product_name')->get();

        $customers = Customer::orderBy('name')->get();
        $orders = Order::orderByDesc('id')->get();

        return view('livewire.ledger.index', compact(
            'income', 'cost', 'profit', 'sales', 'purchases', 'inventories', 'customers', 'orders'
        ));
    }
}
