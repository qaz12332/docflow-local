<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\Document;
use App\Models\Order;
use App\Support\ActivityLogger;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Files extends Component
{
    use WithPagination;
    use ExportsCsv;

    public string $search = '';
    public string $filterType = '';
    public string $filterCustomer = '';
    public string $filterSource = ''; // 'document' | 'customer_file' | ''

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterType(): void
    {
        $this->resetPage();
    }

    public function updatingFilterCustomer(): void
    {
        $this->resetPage();
    }

    public function updatingFilterSource(): void
    {
        $this->resetPage();
    }

    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = Document::query()->with('customer');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('doc_no', 'like', "%{$this->search}%")
                    ->orWhere('title', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }
        if ($this->filterCustomer !== '') {
            $query->where('customer_id', $this->filterCustomer);
        }

        $allTypes = config('document_types.types', []);
        $rows = $query->orderByDesc('id')->get();
        $headers = ['文档号', '类型', '标题', '往来方', '签发日期', '有效期至'];
        $data = $rows->map(fn ($d) => [
            $d->doc_no,
            $allTypes[$d->type]['label'] ?? $d->type,
            $d->title,
            $d->customer?->name ?? '',
            $d->issued_date?->format('Y-m-d') ?? '',
            $d->valid_until?->format('Y-m-d') ?? '',
        ])->all();

        ActivityLogger::exported('file', '导出附件与资料 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('附件与资料_' . date('Ymd') . '.csv', $headers, $data);
    }

    /**
     * 删除客户上传的证件文件。
     */
    public function deleteCustomerFile(int $fileId): void
    {
        $file = CustomerFile::find($fileId);
        if (! $file) return;

        $fullPath = storage_path('app/public/' . $file->file_path);
        if (file_exists($fullPath)) @unlink($fullPath);
        $fileName = $file->file_name; // 删除类埋点：先取快照，后删除
        $file->delete();

        ActivityLogger::deleted('file', $fileId, $fileName);
        session()->flash('notify', '证件文件已删除');
    }

    /**
     * 从报价单 / 送货单 一键生成销售订单，并双向联动：
     * - 订单记录 source_document_id（订单关联来源文档，先有报价才有订单）
     * - 自动复制客户与明细行，跳转订单编辑页补全
     */
    public function createOrderFromDoc(int $docId): ?\Livewire\Features\SupportRedirects\Redirector
    {
        $doc = Document::with('customer')->findOrFail($docId);

        // 白名单：只有「销售合同」和「送货单」才承载可成交的商品明细。
        // SDS / 说明书 / 报价单等类型没有 data['items'] 或不代表成交，
        // 若放行会凭空生成金额为 0 的空订单，污染订单列表与应收账龄统计。
        if (! in_array($doc->type, ['contract', 'delivery'], true)) {
            session()->flash('error', '该类型文档不支持生成订单（仅「销售合同」「送货单」可生成销售订单）。');

            return null;
        }

        // v5.9.0 服务端兜底：送货单已关联订单 → 不再重复建单，直接跳转到已关联订单。
        if ($doc->type === 'delivery' && $doc->order_id) {
            $linked = Order::find($doc->order_id);
            if ($linked) {
                session()->flash('notify', '该送货单已关联订单：' . $linked->order_no . '，无需重复生成。');

                return redirect()->route('orders.edit', $linked->id);
            }
        }

        // 防御：若该文档已生成过订单，直接跳转到已有订单，避免重复创建
        // （视图层面已在已有订单时隐藏按钮，这里再做一层保护，防止被直接调用）
        $existing = Order::where('source_document_id', $docId)->first();
        if ($existing) {
            session()->flash('notify', '该单据已生成订单：' . $existing->order_no);

            return redirect()->route('orders.edit', $existing->id);
        }

        // 解析客户：优先用已关联客户，否则按名称匹配客户库
        $customerId = $doc->customer_id;
        if (! $customerId && ! empty($doc->data['customer_name'])) {
            $c = Customer::where('name', $doc->data['customer_name'])->first();
            if ($c) {
                $customerId = $c->id;
                $doc->customer_id = $c->id;
                $doc->save();
            }
        }

        // 生成销售订单号（与 OrderForm::generateOrderNo / DocumentForm 同规则：取当年最大序号 +1，避免删除后复用）
        $year = now()->year;
        $maxSeq = Order::where('type', Order::TYPE_SALE)
            ->whereYear('created_at', $year)
            ->whereNotNull('order_no')
            ->get(['order_no'])
            ->map(fn ($o) => (int) substr((string) strrchr($o->order_no, '-') ?: '0', 1))
            ->max() ?? 0;
        $orderNo = sprintf('XS-%d-%04d', $year, $maxSeq + 1);

        // 订单日期与来源单据签发日保持一致（而非 now()），保证对账单「到期日=订单日+30天」口径统一
        $orderDate = $doc->issued_date?->format('Y-m-d') ?? now()->format('Y-m-d');

        // 合同 → 草稿；送货单 → 已发货（并自动关联本送货单）
        $isDelivery = $doc->type === 'delivery';
        $order = Order::create([
            'order_no'           => $orderNo,
            'customer_id'        => $customerId,
            'source_document_id' => $doc->id,
            'type'               => Order::TYPE_SALE,
            'status'             => $isDelivery ? Order::STATUS_SHIPPED : Order::STATUS_DRAFT,
            'order_date'         => $orderDate,
            'delivery_date'      => $isDelivery ? ($doc->issued_date?->format('Y-m-d') ?? null) : null,
            'total_amount'       => '0.00',
            'remark'             => '由 ' . $doc->doc_no . ' 生成',
        ]);

        // 复制明细（合同含单价；跳过完全空白行，避免生成空订单行）
        $total = 0;
        foreach (($doc->data['items'] ?? []) as $it) {
            if (($it['name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $qty = is_numeric($it['qty'] ?? null) ? (float) $it['qty'] : 0;
            $price = is_numeric($it['price'] ?? null) ? (float) $it['price'] : 0;
            $amount = is_numeric($it['amount'] ?? null) ? (float) $it['amount'] : 0;
            // 金额优先用手填值；未填金额则按 单价×数量 推算（与订单口径一致）
            $subtotal = $amount > 0 ? $amount : $qty * $price;
            $total += $subtotal;
            $order->items()->create([
                'product_id'   => $it['product_id'] ?? null,
                'product_name' => $it['name'] ?? '',
                'spec'         => $it['spec'] ?? null,
                'qty'          => $qty,
                'unit'         => $it['unit'] ?? null,
                'unit_price'   => $price,
                'subtotal'     => number_format($subtotal, 2, '.', ''),
                'remark'       => $it['remark'] ?? null,
            ]);
        }
        $order->update(['total_amount' => number_format($total, 2, '.', '')]);

        // 送货单生成订单后，把送货单关联到这张新订单（"关联的订单状态显示为已发货"）
        if ($isDelivery) {
            $doc->update(['order_id' => $order->id]);
        }

        $statusLabel = $isDelivery ? '已发货' : '草稿';
        session()->flash('notify', '已从 ' . $doc->doc_no . ' 生成销售订单（' . $statusLabel . '）' . $orderNo);

        return redirect()->route('orders.edit', $order->id);
    }

    public function render(): View
    {
        $allTypes = config('document_types.types', []);
        $customers = Customer::orderBy('name')->get(['id', 'name']);

        // ── 生成文档列表 ──
        $showDocs = ($this->filterSource === '' || $this->filterSource === 'document');
        $docQuery = Document::query();
        if ($this->search !== '' && $showDocs) {
            $docQuery->where(function ($q) {
                $q->where('doc_no', 'like', "%{$this->search}%")
                    ->orWhere('title', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterType !== '' && $showDocs) {
            $docQuery->where('type', $this->filterType);
        }
        if ($this->filterCustomer !== '' && $showDocs) {
            $docQuery->where('customer_id', $this->filterCustomer);
        }
        $docs = $showDocs ? $docQuery->with(['generatedOrders', 'customer'])->orderByDesc('id')->paginate(18, pageName: 'docs') : new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 18);

        // ── 客户证件文件列表 ──
        $showCustFiles = ($this->filterSource === '' || $this->filterSource === 'customer_file');
        $cfQuery = CustomerFile::with('customer');
        if ($this->search !== '' && $showCustFiles) {
            $cfQuery->where('file_name', 'like', "%{$this->search}%");
        }
        if ($this->filterCustomer !== '' && $showCustFiles) {
            $cfQuery->where('customer_id', $this->filterCustomer);
        }
        $custFiles = $showCustFiles ? $cfQuery->orderByDesc('id')->paginate(18, pageName: 'cfiles') : new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 18);

        return view('livewire.files.index', compact('docs', 'custFiles', 'allTypes', 'customers'));
    }
}
