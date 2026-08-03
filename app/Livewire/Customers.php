<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Support\ActivityLogger;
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
        $customer = Customer::withCount(['orders', 'documents'])->findOrFail($id);

        // 有关联订单或单据的客户不能删：软删除不会触发外键置空，
        // 会导致这些已入账业务的客户归属变成「未知客户」、丢失审计关联。
        // 请先处理（退回/作废）其业务，或保留客户档案；仅当无任何业务记录时才允许删除。
        if ($customer->orders_count > 0 || $customer->documents_count > 0) {
            session()->flash('notify', '该客户已有 ' . $customer->orders_count . ' 笔订单、' . $customer->documents_count . ' 张单据，不能直接删除。请先处理（退回/作废）其关联业务，或保留客户档案。');

            return;
        }

        $name = $customer->name; // 删除类埋点：先取快照，后删除
        $customer->delete();

        ActivityLogger::deleted('customer', $id, $name);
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

        ActivityLogger::exported('customer', '导出客户 CSV（' . $rows->count() . ' 条）');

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
