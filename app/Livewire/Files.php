<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Document;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Files extends Component
{
    use WithPagination;

    public string $search = '';
    public string $filterType = '';
    public string $filterCustomer = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterType(): void
    {
        $this->resetPage();
    }

    public function updatingFilterCustomer(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = Document::query();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('doc_no', 'like', "%{$this->search}%")
                    ->orWhere('title', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }
        if ($this->filterCustomer !== '') {
            $query->where('customer_id', $this->filterCustomer);
        }

        $docs = $query->orderByDesc('id')->paginate(18);
        $allTypes = config('document_types.types', []);
        $customers = Customer::orderBy('name')->get(['id', 'name']);

        return view('livewire.files.index', compact('docs', 'allTypes', 'customers'));
    }
}
