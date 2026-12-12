<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductFile;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * 产品详情页：展示产品资料，并管理产品附件（说明书 / SDS / 其他）。
 *
 * 附件的 manual/msds 类型键与单据类型注册表解耦，不受单据 manual/msds 启用开关影响。
 */
#[Layout('layouts.app')]
class ProductShow extends Component
{
    use WithFileUploads;

    public int $productId;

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
        Product::findOrFail($id);
    }

    /**
     * 上传产品附件：类型白名单 manual/msds/other，图片或 PDF，单文件不超过 10MB。
     * 物理文件按 product-files/<product_id>/<时间戳>_<随机>.<扩展名> 重命名保存。
     */
    public function upload(): void
    {
        $this->validate([
            'uploadFile' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'uploadFileType' => 'required|in:manual,msds,other',
        ], [], [
            'uploadFile' => '附件文件',
            'uploadFileType' => '附件类型',
        ]);

        $extension = strtolower($this->uploadFile->getClientOriginalExtension());
        $fileName = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $path = $this->uploadFile->storeAs('product-files/' . $this->productId, $fileName, 'public');

        ProductFile::create([
            'product_id' => $this->productId,
            'file_name'  => $this->uploadFile->getClientOriginalName(),
            'file_path'  => $path,
            'file_type'  => $this->uploadFileType,
            'file_size'  => (int) $this->uploadFile->getSize(),
        ]);

        $this->uploadFile = null;
        session()->flash('notify_file', '附件已上传');
    }

    /**
     * 删除本产品附件：同时删除 DB 记录与物理文件，禁止跨产品删除。
     */
    public function deleteFile(int $fileId): void
    {
        $file = ProductFile::where('id', $fileId)
            ->where('product_id', $this->productId)
            ->first();

        if (! $file) {
            return;
        }

        // 走 public disk 删除：与 storeAs 使用的磁盘一致，测试 fake 盘与生产均正确。
        Storage::disk('public')->delete($file->file_path);

        $fileName = $file->file_name; // 删除类埋点：先取快照，后删除
        $file->delete();

        ActivityLogger::deleted('file', $fileId, $fileName);
        session()->flash('notify_file', '附件已删除');
    }

    public function render(): View
    {
        $product = Product::findOrFail($this->productId);
        $files = $product->files()->orderByDesc('id')->get();

        return view('livewire.products.show', compact('product', 'files'));
    }
}
