<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\CustomerFile;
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
    public string $filterSource = ''; // 'document' | 'customer_file' | ''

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

    public function updatingFilterSource(): void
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

    /**
     * 删除客户上传的证件文件。
     */
    public function deleteCustomerFile(int $fileId): void
    {
        $file = CustomerFile::find($fileId);
        if (! $file) return;

        $fullPath = storage_path('app/public/' . $file->file_path);
        if (file_exists($fullPath)) @unlink($fullPath);
        $file->delete();
        session()->flash('notify', '证件文件已删除');
    }

    public function render(): View
    {
        $allTypes = config('document_types.types', []);
        $customers = Customer::orderBy('name')->get(['id', 'name']);

        // ── 生成文档列表 ──
        $showDocs = ($this->filterSource === '' || $this->filterSource === 'document');
        $docQuery = Document::query();
        if ($this->search !== '' && $showDocs) {
            $docQuery->where(function ($q) {
                $q->where('doc_no', 'like', "%{$this->search}%")
                    ->orWhere('title', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterType !== '' && $showDocs) {
            $docQuery->where('type', $this->filterType);
        }
        if ($this->filterCustomer !== '' && $showDocs) {
            $docQuery->where('customer_id', $this->filterCustomer);
        }
        $docs = $showDocs ? $docQuery->orderByDesc('id')->paginate(18, pageName: 'docs') : new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 18);

        // ── 客户证件文件列表 ──
        $showCustFiles = ($this->filterSource === '' || $this->filterSource === 'customer_file');
        $cfQuery = CustomerFile::with('customer');
        if ($this->search !== '' && $showCustFiles) {
            $cfQuery->where('file_name', 'like', "%{$this->search}%");
        }
        if ($this->filterCustomer !== '' && $showCustFiles) {
            $cfQuery->where('customer_id', $this->filterCustomer);
        }
        $custFiles = $showCustFiles ? $cfQuery->orderByDesc('id')->paginate(18, pageName: 'cfiles') : new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 18);

        return view('livewire.files.index', compact('docs', 'custFiles', 'allTypes', 'customers'));
    }
}
