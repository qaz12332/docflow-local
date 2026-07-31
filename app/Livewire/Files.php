<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Document;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Files extends Component
{
    use WithPagination;
    use ExportsCsv;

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

    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = Document::query()->with('customer');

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

        $allTypes = config('document_types.types', []);
        $rows = $query->orderByDesc('id')->get();
        $headers = ['文档号', '类型', '标题', '往来方', '签发日期', '有效期至'];
        $data = $rows->map(fn ($d) => [
            $d->doc_no,
            $allTypes[$d->type]['label'] ?? $d->type,
            $d->title,
            $d->customer->name ?? '',
            $d->issued_date?->format('Y-m-d') ?? '',
            $d->valid_until?->format('Y-m-d') ?? '',
        ])->all();

        return $this->csvResponse('文件资源_' . date('Ymd') . '.csv', $headers, $data);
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
