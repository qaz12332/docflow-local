<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class CustomerForm extends Component
{
    use WithFileUploads;

    public ?int $customerId = null;

    // 基本信息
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

    // 开票资料（从营业执照 / 开票收款资料提取）
    public string $tax_number = '';
    public string $bank_name = '';
    public string $bank_account = '';

    // 收货信息
    public string $shipping_address = '';

    // 证件文件上传
    public $uploadFile = null;
    public string $uploadFileType = 'license';

    public array $levels = ['A', 'B', 'C'];
    public array $fileTypeOptions = [
        'license'      => '营业执照',
        'invoice_info' => '开票资料（收款信息）',
        'other'         => '其他文件',
    ];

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
            $this->tax_number = $c->tax_number ?? '';
            $this->bank_name = $c->bank_name ?? '';
            $this->bank_account = $c->bank_account ?? '';
            $this->shipping_address = $c->shipping_address ?? '';
        } else {
            // 新增时预填自动编号，用户可手动修改或留空（保存时再补）
            $this->code = $this->nextCustomerCode();
        }
    }

    /**
     * 生成下一个客户编号：CUS- + 现有最大序号 + 1（3 位补零）。
     */
    protected function nextCustomerCode(): string
    {
        return $this->nextCode(Customer::class, 'code', 'CUS-');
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
        if (! $this->customerId && empty($this->code)) {
            $this->code = $this->nextCustomerCode();
        }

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
            'tax_number' => 'nullable|string|max:60',
            'bank_name' => 'nullable|string|max:120',
            'bank_account' => 'nullable|string|max:60',
            'shipping_address' => 'nullable|string',
            'category' => 'nullable|string|max:60',
            'level' => 'nullable|string|max:10',
            'credit_limit' => 'nullable|numeric',
            'remark' => 'nullable|string',
        ]);

        if ($this->customerId) {
            $customer = Customer::findOrFail($this->customerId);
            $customer->update($data);
            ActivityLogger::updated($customer, 'customer', $customer->name);
            session()->flash('notify', '已更新客户');
        } else {
            $customer = Customer::create($data);
            $this->customerId = $customer->id;
            ActivityLogger::created($customer, 'customer', $customer->name);
            session()->flash('notify', '已新增客户，可继续上传证件文件');
        }

        return redirect()->route('customers.index');
    }

    /**
     * 上传客户证件文件。
     */
    public function uploadCustomerFile(): void
    {
        if (empty($this->code)) {
            $this->code = $this->nextCustomerCode();
        }

        if (! $this->customerId) {
            // 先保存客户基本信息才能上传文件
            $this->credit_limit = $this->credit_limit === '' || $this->credit_limit === null
                ? null : $this->credit_limit;

            $data = $this->validate([
                'name' => 'required|string|max:255',
                'code' => 'nullable|string|max:60',
                'contact_name' => 'nullable|string|max:120',
                'phone' => 'nullable|string|max:60',
                'email' => 'nullable|email|max:160',
                'address' => 'nullable|string',
                'tax_number' => 'nullable|string|max:60',
                'bank_name' => 'nullable|string|max:120',
                'bank_account' => 'nullable|string|max:60',
                'shipping_address' => 'nullable|string',
                'category' => 'nullable|string|max:60',
                'level' => 'nullable|string|max:10',
                'credit_limit' => 'nullable|numeric',
                'remark' => 'nullable|string',
            ]);

            $customer = Customer::create($data);
            $this->customerId = $customer->id;
        }

        $this->validate([
            'uploadFile' => 'required|file|max:10240', // 最大 10MB
            'uploadFileType' => 'required|in:license,invoice_info,other',
        ]);

        $dir = 'customers/' . $this->customerId;
        $path = $this->uploadFile->store($dir, 'public');

        CustomerFile::create([
            'customer_id' => $this->customerId,
            'file_name'   => $this->uploadFile->getClientOriginalName(),
            'file_path'   => $path,
            'file_type'   => $this->uploadFileType,
            'file_size'   => $this->uploadFile->getSize(),
        ]);

        $this->uploadFile = null;
        session()->flash('notify_file', '文件已上传');
    }

    /**
     * 删除已上传的客户文件。
     */
    public function deleteCustomerFile(int $fileId): void
    {
        $file = CustomerFile::where('id', $fileId)
            ->where('customer_id', $this->customerId)
            ->first();

        if ($file) {
            // 删除物理文件
            $fullPath = storage_path('app/public/' . $file->file_path);
            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }
            $fileName = $file->file_name; // 删除类埋点：先取快照，后删除
            $file->delete();

            ActivityLogger::deleted('file', $fileId, $fileName);
            session()->flash('notify_file', '文件已删除');
        }
    }

    public function render(): View
    {
        $existingFiles = $this->customerId
            ? CustomerFile::where('customer_id', $this->customerId)->orderByDesc('id')->get()
            : collect();

        return view('livewire.customers.form', compact('existingFiles'));
    }
}
