<?php

namespace App\Livewire;

use App\Models\Product;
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
            $this->spec = $p->spec ?? '';
            $this->unit = $p->unit ?? '';
            $this->price = $p->price !== null ? (string) $p->price : null;
            $this->cost = $p->cost !== null ? (string) $p->cost : null;
            $this->supplier = $p->supplier ?? '';
            $this->remark = $p->remark ?? '';
        }
    }

    public function save(): Redirector
    {
        $this->price = $this->price === '' || $this->price === null ? null : $this->price;
        $this->cost = $this->cost === '' || $this->cost === null ? null : $this->cost;

        $data = $this->validate([
            'code' => 'nullable|string|max:60',
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:60',
            'spec' => 'nullable|string|max:120',
            'unit' => 'nullable|string|max:20',
            'price' => 'nullable|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'supplier' => 'nullable|string|max:160',
            'remark' => 'nullable|string',
        ]);

        if ($this->productId) {
            Product::findOrFail($this->productId)->update($data);
            session()->flash('notify', '已更新产品');
        } else {
            Product::create($data);
            session()->flash('notify', '已新增产品');
        }

        return redirect()->route('products.index');
    }

    public function render(): View
    {
        return view('livewire.products.form');
    }
}
