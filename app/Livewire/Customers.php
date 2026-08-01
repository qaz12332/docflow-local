<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Customers extends Component
{
    use WithPagination;
    use ExportsCsv;

    public string $search = '';
    public string $filterCategory = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterCategory(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        Customer::findOrFail($id)->delete();
        session()->flash('notify', '已删除客户');
    }

    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = Customer::query();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('contact_name', 'like', "%{$this->search}%")
                    ->orWhere('phone', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterCategory !== '') {
            $query->where('category', $this->filterCategory);
        }

        $rows = $query->orderBy('name')->get();
        $headers = ['编号', '客户名称', '联系人', '电话', '邮箱', '地址', '分类', '分级', '信用额度', '备注'];
        $data = $rows->map(fn ($c) => [
            $c->code ?? '',
            $c->name,
            $c->contact_name ?? '',
            $c->phone ?? '',
            $c->email ?? '',
            $c->address ?? '',
            $c->category ?? '',
            $c->level ?? '',
            $c->credit_limit ?? '',
            $c->remark ?? '',
        ])->all();

        return $this->csvResponse('客户档案_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function render(): View
    {
        $query = Customer::query();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('contact_name', 'like', "%{$this->search}%")
                    ->orWhere('phone', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%");
            });
        }

        if ($this->filterCategory !== '') {
            $query->where('category', $this->filterCategory);
        }

        $customers = $query->orderBy('name')
            ->withCount('documents')
            ->with('latestDocument')
            ->paginate(15);
        $categories = Customer::whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $docTypes = config('document_types.types', []);

        return view('livewire.customers.index', compact('customers', 'categories', 'docTypes'));
    }
}
