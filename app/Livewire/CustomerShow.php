<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\Document;
use App\Models\Order;
use App\Models\SalesRecord;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class CustomerShow extends Component
{
    public int $customerId;

    public function mount($id): void
    {
        $this->customerId = (int) $id;
    }

    /**
     * v5.10.0：客户详情「业务进度」——对草稿销售订单一键开送货单（复用 Order::createDeliveryDocument）。
     */
    public function generateDelivery(int $orderId): ?Redirector
    {
        $order = Order::where('id', $orderId)
            ->where('customer_id', $this->customerId)
            ->where('type', Order::TYPE_SALE)
            ->where('status', Order::STATUS_DRAFT)
            ->firstOrFail();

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
        $customer = Customer::findOrFail($this->customerId);

        $documents = Document::where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->paginate(10, pageName: 'docs');

        $orders = Order::where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->get();

        $sales = SalesRecord::where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->get();

        $customerFiles = CustomerFile::where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->get();

        // v5.10.0：业务进度用 —— 每个订单对应的送货单（keyBy order_id）
        $orderDeliveries = $orders->isEmpty()
            ? collect()
            : Document::where('type', 'delivery')
                ->whereIn('order_id', $orders->pluck('id'))
                ->orderByDesc('id')
                ->get()
                ->keyBy('order_id');

        // v5.10.0：业务进度用 —— order_no => 最新一张含该订单的对账单 id（精确匹配 order_no）
        $orderStatements = [];
        if ($orders->isNotEmpty()) {
            $orderNos = $orders->pluck('order_no')->filter()->map(fn ($no) => (string) $no)->values()->all();
            if (! empty($orderNos)) {
                $statements = Document::where('type', 'statement')
                    ->where('customer_id', $customer->id)
                    ->orderByDesc('id')
                    ->get();
                foreach ($statements as $statement) {
                    $nos = collect($statement->data['items'] ?? [])->pluck('order_no')->filter()->all();
                    foreach ($nos as $no) {
                        $key = (string) $no;
                        if (in_array($key, $orderNos, true) && ! isset($orderStatements[$key])) {
                            $orderStatements[$key] = $statement->id;
                        }
                    }
                }
            }
        }

        $allTypes = config('document_types.types', []);

        return view('livewire.customers.show', compact(
            'customer', 'documents', 'orders', 'sales', 'customerFiles', 'allTypes',
            'orderDeliveries', 'orderStatements'
        ));
    }
}
