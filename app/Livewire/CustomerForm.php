<?php

namespace App\Livewire;

use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class CustomerForm extends Component
{
    public ?int $customerId = null;

    public string $code = '';
    public string $name = '';
    public string $contact_name = '';
    public string $phone = '';
    public string $email = '';
    public string $address = '';
    public string $category = '';
    public string $level = '';
    public ?string $credit_limit = null;
    public string $remark = '';

    public array $levels = ['A', 'B', 'C'];

    public function mount(?int $id = null): void
    {
        if ($id) {
            $c = Customer::findOrFail($id);
            $this->customerId = $c->id;
            $this->code = $c->code ?? '';
            $this->name = $c->name ?? '';
            $this->contact_name = $c->contact_name ?? '';
            $this->phone = $c->phone ?? '';
            $this->email = $c->email ?? '';
            $this->address = $c->address ?? '';
            $this->category = $c->category ?? '';
            $this->level = $c->level ?? '';
            $this->credit_limit = $c->credit_limit !== null ? (string) $c->credit_limit : null;
            $this->remark = $c->remark ?? '';
        }
    }

    public function save(): Redirector
    {
        $this->credit_limit = $this->credit_limit === '' || $this->credit_limit === null
            ? null
            : $this->credit_limit;

        $data = $this->validate([
            'code' => 'nullable|string|max:60',
            'name' => 'required|string|max:255',
            'contact_name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:160',
            'address' => 'nullable|string',
            'category' => 'nullable|string|max:60',
            'level' => 'nullable|string|max:10',
            'credit_limit' => 'nullable|numeric',
            'remark' => 'nullable|string',
        ]);

        if ($this->customerId) {
            Customer::findOrFail($this->customerId)->update($data);
            session()->flash('notify', '已更新客户');
        } else {
            Customer::create($data);
            session()->flash('notify', '已新增客户');
        }

        return redirect()->route('customers.index');
    }

    public function render(): View
    {
        return view('livewire.customers.form');
    }
}
