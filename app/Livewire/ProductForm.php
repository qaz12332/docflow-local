<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class ProductForm extends Component
{
    public ?int $productId = null;

    public string $code = '';
    public string $name = '';
    public string $category = '';
    public string $series = '';
    public string $spec = '';
    public string $unit = '';
    public ?string $price = null;
    public ?string $cost = null;
    public string $supplier = '';
    public string $remark = '';

    public function mount(?int $id = null): void
    {
        if ($id) {
            $p = Product::findOrFail($id);
            $this->productId = $p->id;
            $this->code = $p->code ?? '';
            $this->name = $p->name ?? '';
            $this->category = $p->category ?? '';
            $this->series = $p->series ?? '';
            $this->spec = $p->spec ?? '';
            $this->unit = $p->unit ?? '';
            $this->price = $p->price !== null ? (string) $p->price : null;
            $this->cost = $p->cost !== null ? (string) $p->cost : null;
            $this->supplier = $p->supplier ?? '';
            $this->remark = $p->remark ?? '';
        } else {
            // 新增时预填自动编号，用户可手动修改或留空（保存时再补）
            $this->code = $this->nextProductCode();
        }
    }

    /**
     * 生成下一个产品编号：P- + 现有最大序号 + 1（3 位补零）。
     */
    protected function nextProductCode(): string
    {
        return $this->nextCode(Product::class, 'code', 'P-');
    }

    /**
     * 通用：取某模型字段中匹配前缀的现有最大尾号，返回 前缀 + (尾号+1) 补零。
     */
    protected function nextCode(string $model, string $column, string $prefix): string
    {
        $max = 0;
        foreach ($model::where($column, 'like', $prefix . '%')->pluck($column) as $val) {
            if (preg_match('/(\d+)$/', (string) $val, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return $prefix . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
    }

    public function save(): Redirector
    {
        if (! $this->productId && empty($this->code)) {
            $this->code = $this->nextProductCode();
        }

        $this->price = $this->price === '' || $this->price === null ? null : $this->price;
        $this->cost = $this->cost === '' || $this->cost === null ? null : $this->cost;

        $data = $this->validate([
            'code' => 'nullable|string|max:60',
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:60',
            'series' => 'nullable|string|max:60',
            'spec' => 'nullable|string|max:120',
            'unit' => 'nullable|string|max:20',
            'price' => 'nullable|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'supplier' => 'nullable|string|max:160',
            'remark' => 'nullable|string',
        ]);

        if ($this->productId) {
            $product = Product::findOrFail($this->productId);
            $product->update($data);
            ActivityLogger::updated($product, 'product', $product->name);
            session()->flash('notify', '已更新产品');
        } else {
            $product = Product::create($data);
            ActivityLogger::created($product, 'product', $product->name);
            session()->flash('notify', '已新增产品');
        }

        return redirect()->route('products.index');
    }

    public function render(): View
    {
        return view('livewire.products.form');
    }
}
