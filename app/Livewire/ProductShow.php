<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductFile;
use App\Support\ActivityLogger;
use App\Traits\SearchesProducts;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * 产品详情页：展示产品资料，并管理产品附件（说明书 / SDS / 其他）。
 *
 * v2.0：一份资料可挂多个产品（BelongsToMany），上传/编辑/删除只动本体与中间表，
 * 不碰库存 / 记账 / 财务。manual/msds 类型键与单据类型注册表解耦。
 * v2.1：适用产品勾选改为搜索式多选，多对多关系与写库逻辑逐字不变。
 */
#[Layout('layouts.app')]
class ProductShow extends Component
{
    use WithFileUploads;
    use SearchesProducts;

    public int $productId;

    /** 上传时勾选的适用产品，默认含当前产品。 */
    public array $attachedProductIds = [];

    /** 正在编辑适用产品的资料 id；null = 无展开行。 */
    public ?int $editingFileId = null;

    /** 编辑态勾选的适用产品。 */
    public array $editProductIds = [];

    /** 上传区产品搜索词；空词不铺全量列表。 */
    public string $productSearch = '';

    /** 行内编辑区产品搜索词。 */
    public string $editProductSearch = '';

    /** @var \Illuminate\Http\UploadedFile|null Livewire 文件上传属性保持无类型声明。 */
    public $uploadFile = null;

    public string $uploadFileType = 'manual';

    /** 产品附件类型选项：与单据类型注册表无关。 */
    public array $fileTypeOptions = [
        'manual' => '说明书',
        'msds'   => 'SDS',
        'other'  => '其他',
    ];

    public function mount(int $id): void
    {
        $this->productId = $id;
        $this->attachedProductIds = [$id]; // 默认勾当前产品
        Product::findOrFail($id);
    }

    /** 搜索结果点一下：切换该产品进/出上传勾选数组。 */
    public function toggleAttachedProduct(int $productId): void
    {
        $this->attachedProductIds = $this->toggleProductId($this->attachedProductIds, $productId);
    }

    /** 已选标签的 × ：从上传勾选数组移除该产品。 */
    public function removeAttachedProduct(int $productId): void
    {
        $this->attachedProductIds = $this->removeProductId($this->attachedProductIds, $productId);
    }

    /** 搜索结果点一下：切换该产品进/出编辑勾选数组。 */
    public function toggleEditProduct(int $productId): void
    {
        $this->editProductIds = $this->toggleProductId($this->editProductIds, $productId);
    }

    /** 已选标签的 × ：从编辑勾选数组移除该产品。 */
    public function removeEditProduct(int $productId): void
    {
        $this->editProductIds = $this->removeProductId($this->editProductIds, $productId);
    }

    /**
     * 上传资料：白名单/大小/路径规范逐字不变，写 1 条本体 + N 条 link。
     * 目录取第一个已选产品 id，保持历史路径语义；已选来自搜索式多选。
     */
    public function uploadAttachment(): void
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
        $file->products()->attach($ids); // 一条本体 + N 条 link

        $this->uploadFile = null;
        session()->flash('notify_file', '附件已上传');
    }

    /**
     * 删除资料：经当前产品的 files() 关联定位（越权拦截），
     * detach 全部 link → 删本体与物理文件 → 保留原有删除埋点。
     */
    public function deleteFile(int $fileId): void
    {
        $product = Product::findOrFail($this->productId);
        $file = $product->files()->whereKey($fileId)->first();

        if (! $file) {
            return;
        }

        $file->products()->detach();
        Storage::disk('public')->delete($file->file_path);

        $fileName = $file->file_name; // 删除类埋点：先取快照，后删除
        $file->delete();

        ActivityLogger::deleted('file', $fileId, $fileName);
        session()->flash('notify_file', '附件已删除');
    }

    /** 行内编辑适用产品：经关联定位防越权，回填当前已挂产品 id。 */
    public function editFileProducts(int $fileId): void
    {
        $product = Product::findOrFail($this->productId);
        $file = $product->files()->whereKey($fileId)->first();

        if (! $file) {
            return;
        }

        $this->editingFileId = $fileId;
        $this->editProductSearch = ''; // 每次展开从空词开始，避免上一次的搜索词残留
        $this->editProductIds = $file->products()->pluck('products.id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function cancelFileProductsEdit(): void
    {
        $this->editingFileId = null;
        $this->editProductIds = [];
        $this->editProductSearch = '';
    }

    /** 保存适用产品：只 sync 中间表，本体字段与磁盘文件一律不动。 */
    public function updateFileProducts(int $fileId): void
    {
        $this->editProductIds = array_values(array_unique(
            array_map('intval', $this->editProductIds)
        ));

        $this->validate([
            'editProductIds' => 'required|array|min:1',
            'editProductIds.*' => 'integer|exists:products,id',
        ], [], [
            'editProductIds' => '适用产品',
        ]);

        $product = Product::findOrFail($this->productId);
        $file = $product->files()->whereKey($fileId)->first();

        if (! $file) {
            return;
        }

        $file->products()->sync($this->editProductIds);
        $this->cancelFileProductsEdit();
        session()->flash('notify_file', '适用产品已更新');
    }

    /**
     * 从详情页删除产品（手机列表移除了操作列，删除入口收敛到这里）。
     * 复用与 Products::delete 相同的埋点口径，删除后回产品库。
     */
    public function deleteProduct(): \Illuminate\Http\RedirectResponse
    {
        $product = Product::findOrFail($this->productId);
        $name = $product->name;
        $product->delete();

        ActivityLogger::deleted('product', $product->id, $name);
        session()->flash('notify', '已删除产品');

        return redirect()->route('products.index');
    }

    public function render(): View
    {
        $product = Product::findOrFail($this->productId);
        $files = $product->files()->with('products')->orderByDesc('id')->get(); // 预载避免 N+1
        // 搜索式：两个区域各自按自己的关键词过滤，无词不铺全量；已选 ids 解析为可移除标签。
        $productOptions = $this->filterProductOptions($this->productSearch);
        $editProductOptions = $this->filterProductOptions($this->editProductSearch);
        $attachedProductChips = $this->productChips($this->attachedProductIds);
        $editProductChips = $this->productChips($this->editProductIds);

        return view('livewire.products.show', compact(
            'product',
            'files',
            'productOptions',
            'editProductOptions',
            'attachedProductChips',
            'editProductChips'
        ));
    }
}
