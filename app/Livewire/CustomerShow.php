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

#[Layout('layouts.app')]
class CustomerShow extends Component
{
    public int $customerId;

    public function mount($id): void
    {
        $this->customerId = (int) $id;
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

        $allTypes = config('document_types.types', []);

        return view('livewire.customers.show', compact('customer', 'documents', 'orders', 'sales', 'customerFiles', 'allTypes'));
    }
}
