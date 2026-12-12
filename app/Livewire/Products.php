<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Support\ActivityLogger;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Products extends Component
{
    use WithPagination;
    use ExportsCsv;

    public string $search = '';
    public string $filterCategory = '';
    public string $filterSeries = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterCategory(): void
    {
        $this->resetPage();
    }

    public function updatingFilterSeries(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        $product = Product::findOrFail($id);
        $name = $product->name; // 删除类埋点：先取快照，后删除
        $product->delete();

        ActivityLogger::deleted('product', $id, $name);
        session()->flash('notify', '已删除产品');
    }

    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = Product::query();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%")
                    ->orWhere('spec', 'like', "%{$this->search}%")
                    ->orWhere('supplier', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterCategory !== '') {
            $query->where('category', $this->filterCategory);
        }

        if ($this->filterSeries !== '') {
            $query->where('series', $this->filterSeries);
        }

        $rows = $query->orderBy('name')->get();
        $headers = ['编号', '产品名称', '分类', '系列', '规格', '单位', '标准售价', '成本价', '默认供应商', '备注'];
        $data = $rows->map(fn ($p) => [
            $p->code ?? '',
            $p->name,
            $p->category ?? '',
            $p->series ?? '',
            $p->spec ?? '',
            $p->unit ?? '',
            $p->price !== null ? (string) $p->price : '',
            $p->cost !== null ? (string) $p->cost : '',
            $p->supplier ?? '',
            $p->remark ?? '',
        ])->all();

        ActivityLogger::exported('product', '导出产品 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('产品库_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function render(): View
    {
        $query = Product::query();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%")
                    ->orWhere('spec', 'like', "%{$this->search}%")
                    ->orWhere('supplier', 'like', "%{$this->search}%");
            });
        }

        if ($this->filterCategory !== '') {
            $query->where('category', $this->filterCategory);
        }

        if ($this->filterSeries !== '') {
            $query->where('series', $this->filterSeries);
        }

        $products = $query->orderBy('name')->paginate(15);
        $categories = Product::whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');
        $seriesOptions = Product::whereNotNull('series')
            ->where('series', '<>', '')
            ->distinct()
            ->orderBy('series')
            ->pluck('series');

        return view('livewire.products.index', compact('products', 'categories', 'seriesOptions'));
    }
}
