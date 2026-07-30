<?php

namespace App\Livewire;

use App\Models\CompanySetting;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Settings extends Component
{
    public ?CompanySetting $setting = null;

    public string $company_name = '';
    public string $brand_name = '';
    public ?string $tax_number = '';
    public ?string $address = '';
    public ?string $phone = '';
    public ?string $fax = '';
    public ?string $email = '';
    public ?string $bank_name = '';
    public ?string $bank_account = '';

    public bool $saved = false;

    protected function rules(): array
    {
        return [
            'company_name' => 'required|string|max:120',
            'brand_name'   => 'nullable|string|max:60',
            'tax_number'   => 'nullable|string|max:60',
            'address'      => 'nullable|string|max:255',
            'phone'        => 'nullable|string|max:60',
            'fax'          => 'nullable|string|max:60',
            'email'        => 'nullable|email|max:120',
            'bank_name'    => 'nullable|string|max:120',
            'bank_account' => 'nullable|string|max:60',
        ];
    }

    public function mount(): void
    {
        $this->setting = CompanySetting::find(1) ?? new CompanySetting();
        $this->company_name = (string) ($this->setting->company_name ?? '');
        $this->brand_name   = (string) ($this->setting->brand_name ?? '');
        $this->tax_number   = $this->setting->tax_number;
        $this->address      = $this->setting->address;
        $this->phone        = $this->setting->phone;
        $this->fax          = $this->setting->fax;
        $this->email        = $this->setting->email;
        $this->bank_name    = $this->setting->bank_name;
        $this->bank_account = $this->setting->bank_account;
    }

    public function save(): void
    {
        $this->validate();

        CompanySetting::updateOrCreate(
            ['id' => 1],
            [
                'company_name' => $this->company_name,
                'brand_name'   => $this->brand_name ?: null,
                'tax_number'   => $this->tax_number ?: null,
                'address'      => $this->address ?: null,
                'phone'        => $this->phone ?: null,
                'fax'          => $this->fax ?: null,
                'email'        => $this->email ?: null,
                'bank_name'    => $this->bank_name ?: null,
                'bank_account' => $this->bank_account ?: null,
            ]
        );

        $this->saved = true;
        $this->dispatch('notify', message: '公司信息已保存');
    }

    public function render()
    {
        return view('livewire.settings', ['setting' => $this->setting]);
    }
}
