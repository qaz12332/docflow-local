<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductFile;
use App\Support\ActivityLogger;
use App\Traits\SearchesProducts;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\WithFileUploads;

/**
 * 产品表单组件：同页两步向导（第 1 步基本信息 → 第 2 步上传资料）。
 *
 * 保存时机：第 1 步「下一步」落产品（创建拿 id / 编辑 update），第 2 步每次上传即时落；
 * 步骤切换与「完成」只切步骤/跳转，不校验、不落库。save() 作为向后兼容入口保留原语义。
 * v2.1：第 2 步适用产品改搜索式多选，上传校验与写库逻辑逐字不变。
 */
#[Layout('layouts.app')]
class ProductForm extends Component
{
    use WithFileUploads;
    use SearchesProducts;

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

    /** 1 = 基本信息，2 = 上传资料（两步，无第 3 步）。 */
    public int $currentStep = 1;

    /** 第 2 步上传勾选的适用产品；新建在 saveAndContinue 拿到 id 后补齐默认勾选。 */
    public array $attachedProductIds = [];

    /** 第 2 步产品搜索词；空词不铺全量列表。 */
    public string $productSearch = '';

    /**
     * 第 2 步上传属性，沿用 v1.8 已验证的 Livewire 属性名。
     *
     * @var \Illuminate\Http\UploadedFile|null
     */
    public $uploadFile = null;

    /** 附件类型键 manual/msds/other。 */
    public string $uploadFileType = 'manual';

    /** 产品附件类型选项：与单据类型注册表无关。 */
    public array $fileTypeOptions = [
        'manual' => '说明书',
        'msds'   => 'SDS',
        'other'  => '其他',
    ];

    public function mount(?int $id = null): void
    {
        // 默认决定：新增与编辑都定位第 1 步，编辑态仅回填不重复创建。
        $this->currentStep = 1;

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
            $this->attachedProductIds = [$this->productId]; // 编辑：默认勾当前产品
        } else {
            // 新增时预填自动编号，用户可手动修改或留空（保存时再补）
            $this->code = $this->nextProductCode();
        }
    }

    /** 搜索结果点一下：切换该产品进/出第 2 步勾选数组。 */
    public function toggleAttachedProduct(int $productId): void
    {
        $this->attachedProductIds = $this->toggleProductId($this->attachedProductIds, $productId);
    }

    /** 已选标签的 × ：从第 2 步勾选数组移除该产品。 */
    public function removeAttachedProduct(int $productId): void
    {
        $this->attachedProductIds = $this->removeProductId($this->attachedProductIds, $productId);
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

    /**
     * 产品入库唯一核心：校验 10 字段 → create/update → 操作埋点。
     *
     * products.price 为 NOT NULL，空串/null 统一转 '0'（落库 0.00）；
     * cost 保持原有 nullable 逻辑逐字不动。save() 与向导共享本方法。
     */
    private function persistProduct(): Product
    {
        if (! $this->productId && empty($this->code)) {
            $this->code = $this->nextProductCode();
        }

        $this->price = ($this->price === '' || $this->price === null) ? '0' : $this->price;
        $this->cost = ($this->cost === '' || $this->cost === null) ? null : $this->cost;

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
        } else {
            $product = Product::create($data);
            $this->productId = $product->id;
            ActivityLogger::created($product, 'product', $product->name);
        }

        return $product;
    }

    /**
     * 向后兼容入口：存量测试与既有调用直接 call('save')。
     * 语义逐字保留：校验 → 落库 → 对应 flash → 跳 products.index。
     */
    public function save(): Redirector
    {
        $isNew = $this->productId === null;

        $this->persistProduct();

        session()->flash('notify', $isNew ? '已新增产品' : '已更新产品');

        return redirect()->route('products.index');
    }

    /**
     * 第 1 步「下一步」：校验后创建/更新产品拿到 id，补齐默认勾选再进第 2 步。
     * 校验失败由 Livewire 自动回显，留在第 1 步且不落库。
     */
    public function saveAndContinue(): void
    {
        $this->persistProduct();

        if (empty($this->attachedProductIds)) {
            $this->attachedProductIds = [$this->productId]; // 新建：拿到 id 后补默认勾选
        }

        session()->flash('notify', '已保存基本信息，请上传资料');
        $this->currentStep = 2;
    }

    /** 「上一步」：仅减步骤，不校验、不落库，已填/已存值保留。 */
    public function previousStep(): void
    {
        if ($this->currentStep > 1) {
            $this->currentStep--;
        }
    }

    /** 步骤指示器回跳：限 1–2；向前跳要求产品已落库（有 id 才能挂资料）。 */
    public function goToStep(int $step): void
    {
        if ($step < 1 || $step > 2) {
            return;
        }
        if ($step > $this->currentStep && $this->productId === null) {
            return;
        }

        $this->currentStep = $step;
    }

    /**
     * 第 2 步上传资料：即时写 1 条本体 + N 条 link。
     * 方法名绝不可叫 upload（Livewire 内部同名冲突坑），白名单/路径沿用档案页规则。
     */
    public function uploadWizardFile(): void
    {
        // 兼容外部以字符串传入的 id，先归一化为 int 再校验 integer 规则。
        $this->attachedProductIds = array_values(array_unique(
            array_map('intval', $this->attachedProductIds)
        ));

        $this->validate([
            'uploadFile' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'uploadFileType' => 'required|in:manual,msds,other',
            'attachedProductIds' => 'required|array|min:1',
            'attachedProductIds.*' => 'integer|exists:products,id',
        ], [], [
            'uploadFile' => '附件文件',
            'uploadFileType' => '附件类型',
            'attachedProductIds' => '适用产品',
        ]);

        // 第 2 步必有产品 id；防御性兜底，避免产生孤儿附件。
        if ($this->productId === null) {
            return;
        }

        $ids = $this->attachedProductIds;
        $dirId = $ids[0] ?? $this->productId;
        $extension = strtolower($this->uploadFile->getClientOriginalExtension());
        $fileName = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $path = $this->uploadFile->storeAs('product-files/' . $dirId, $fileName, 'public');

        $file = ProductFile::create([
            'file_name'  => $this->uploadFile->getClientOriginalName(),
            'file_path'  => $path,
            'file_type'  => $this->uploadFileType,
            'file_size'  => (int) $this->uploadFile->getSize(),
        ]);
        $file->products()->attach($ids);

        $this->uploadFile = null;
        session()->flash('notify_file', '附件已上传');
    }

    /** 第 2 步「完成」：仅收尾跳转，不重复落库；无 id 兜底回产品库。 */
    public function finishWizard(): Redirector
    {
        if ($this->productId === null) {
            return redirect()->route('products.index');
        }

        return redirect()->route('products.show', $this->productId);
    }

    public function render(): View
    {
        $wizardFiles = collect();
        $productOptions = [];
        $attachedProductChips = [];

        if ($this->productId !== null) {
            $product = Product::findOrFail($this->productId);
            $wizardFiles = $product->files()->with('products')->orderByDesc('id')->get();
            // 搜索式：无关键词不铺全量，已选 ids 解析为可移除的标签。
            $productOptions = $this->filterProductOptions($this->productSearch);
            $attachedProductChips = $this->productChips($this->attachedProductIds);
        }

        return view('livewire.products.form', compact(
            'wizardFiles',
            'productOptions',
            'attachedProductChips'
        ));
    }
}
