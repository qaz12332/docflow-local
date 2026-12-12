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

        // v2.2.0：预加载附件，避免列表逐行读取 files 造成 N+1；查询/筛选/分页/分组逻辑不变。
        $products = $query->with('files')->orderBy('name')->paginate(15);
        $categories = Product::whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');
        $seriesOptions = Product::whereNotNull('series')
            ->where('series', '<>', '')
            ->distinct()
            ->orderBy('series')
            ->pluck('series');

        // v2.0 R3：仅对当前页分组；组内保持 orderBy('name')，命名组按键排序，未分组排最后。
        // 只分组当前页 -> 分页零变化；筛选后的集合分组 -> 与搜索/分类/系列筛选天然叠加。
        // 不建系列实体/空壳产品，查询、筛选、分页、seriesOptions、exportCsv 一律不动。
        $groupedProducts = $products->getCollection()
            ->groupBy(fn ($p) => filled($p->series) ? trim($p->series) : '未分组');
        $ungrouped = $groupedProducts->pull('未分组');
        $groupedProducts = $groupedProducts->sortKeys();
        if ($ungrouped !== null) {
            $groupedProducts->put('未分组', $ungrouped);
        }

        return view('livewire.products.index', compact('products', 'categories', 'seriesOptions', 'groupedProducts'));
    }
}
