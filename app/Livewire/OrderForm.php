<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class OrderForm extends Component
{
    public ?int $orderId = null;

    public string $order_no = '';
    public ?int $customer_id = null;
    public string $type = Order::TYPE_SALE;
    public string $status = Order::STATUS_DRAFT;
    public ?string $order_date = null;
    public ?string $delivery_date = null;
    public string $remark = '';

    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    public string $total_amount_display = '0.00';

    public function mount(?int $id = null): void
    {
        if ($id) {
            $order = Order::with('items')->findOrFail($id);
            $this->orderId = $order->id;
            $this->order_no = $order->order_no;
            $this->customer_id = $order->customer_id;
            $this->type = $order->type;
            $this->status = $order->status;
            $this->order_date = $order->order_date?->format('Y-m-d');
            $this->delivery_date = $order->delivery_date?->format('Y-m-d');
            $this->remark = $order->remark ?? '';
            $this->items = $order->items->map(fn ($it) => [
                'product_id' => $it->product_id,
                'product_name' => $it->product_name,
                'spec' => $it->spec,
                'qty' => $it->qty,
                'unit' => $it->unit,
                'unit_price' => $it->unit_price,
                'subtotal' => $it->subtotal,
                'remark' => $it->remark,
            ])->toArray();
            $this->recalcTotal();
        } else {
            $this->order_date = now()->format('Y-m-d');
            $this->items = [$this->blankItem()];
            $this->recalcTotal();
        }
    }

    protected function blankItem(): array
    {
        return ['product_id' => '', 'product_name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'unit_price' => '', 'subtotal' => '0.00', 'remark' => ''];
    }

    /**
     * 选中产品后，自动带出 产品名称 / 规格 / 单位 / 单价（订单明细列名）。
     * 与 DocumentForm::applyProduct 同款思路，仅字段名对应订单明细。
     */
    public function applyProduct(int $i, $pid = null): void
    {
        if (! isset($this->items[$i])) {
            return;
        }
        $pid = $pid ?: ($this->items[$i]['product_id'] ?? '');
        if (! $pid) {
            return;
        }
        $p = Product::find($pid);
        if (! $p) {
            return;
        }
        if (array_key_exists('product_name', $this->items[$i])) {
            $this->items[$i]['product_name'] = $p->name;
        }
        if (array_key_exists('spec', $this->items[$i])) {
            $this->items[$i]['spec'] = $p->spec ?? '';
        }
        if (array_key_exists('unit', $this->items[$i])) {
            $this->items[$i]['unit'] = $p->unit ?? '';
        }
        if (array_key_exists('unit_price', $this->items[$i])) {
            $this->items[$i]['unit_price'] = $p->price !== null ? (string) $p->price : '';
        }
    }

    public function addItem(): void
    {
        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->recalcTotal();
    }

    public function updatedItems($value, ?string $key = null): void
    {
        // $key 形如 "2.qty"；为 null 表示整个 items 数组被整包替换
        //（增删明细行后 Livewire 整包同步），此时没有具体字段可算，无需重算。
        if ($key === null || ! str_contains($key, '.')) {
            return;
        }
        [$i, $field] = explode('.', $key);
        if (! isset($this->items[$i])) {
            return;
        }
        if (in_array($field, ['qty', 'unit_price'], true)) {
            $qty = is_numeric($this->items[$i]['qty'] ?? null) ? (float) $this->items[$i]['qty'] : 0;
            $price = is_numeric($this->items[$i]['unit_price'] ?? null) ? (float) $this->items[$i]['unit_price'] : 0;
            $this->items[$i]['subtotal'] = number_format($qty * $price, 2, '.', '');
            $this->recalcTotal();
        }
    }

    protected function recalcTotal(): void
    {
        $t = 0;
        foreach ($this->items as $it) {
            $t += is_numeric($it['subtotal'] ?? null) ? (float) $it['subtotal'] : 0;
        }
        $this->total_amount_display = number_format($t, 2, '.', '');
    }

    public function save(): ?Redirector
    {
        // 已结款订单账目已入账（收入/采购记录 + 库存均已联动），不允许再改明细/金额，
        // 否则记账模块里的 SalesRecord.amount / PurchaseRecord.total 会与订单脱节、库存被重复计算。
        // 如需修改，请到「订单列表」先把订单退回（已结款→已对账→已发货→草稿）再编辑。
        $originalStatus = $this->orderId
            ? (Order::find($this->orderId)?->status ?? Order::STATUS_DRAFT)
            : Order::STATUS_DRAFT;

        if ($this->orderId && $originalStatus === Order::STATUS_SETTLED) {
            session()->flash('notify', '该订单已「已结款」、账目已入账，不能直接修改。请先在「订单列表」退回后再改。');

            return redirect()->route('orders.edit', $this->orderId);
        }

        // 禁止在表单里把状态直接改成「已结款」：那样只改了 orders.status，
        // 却绕过了 Orders::advance() → Order::postToLedger()，收入/采购记录与库存都不会生成，
        // 出现「订单显示已结款、记账模块却查无此收入」的静默账实不符。
        if ($this->status === Order::STATUS_SETTLED && $originalStatus !== Order::STATUS_SETTLED) {
            $this->addError('status', '请通过订单列表的「推进状态」完成结款，以确保正确入账。');

            return null;
        }

        // 重新核算
        foreach ($this->items as $i => $it) {
            $qty = is_numeric($it['qty'] ?? null) ? (float) $it['qty'] : 0;
            $price = is_numeric($it['unit_price'] ?? null) ? (float) $it['unit_price'] : 0;
            $this->items[$i]['subtotal'] = number_format($qty * $price, 2, '.', '');
        }
        $total = 0;
        foreach ($this->items as $it) {
            $total += (float) ($it['subtotal'] ?? 0);
        }

        $validated = $this->validate([
            'order_no' => 'nullable|string|max:60',
            'customer_id' => 'nullable|exists:customers,id',
            'type' => 'required|in:sale,purchase',
            'status' => 'required|in:draft,shipped,reconciled,settled',
            'order_date' => 'nullable|date',
            'delivery_date' => 'nullable|date',
            'remark' => 'nullable|string',
        ]);

        $orderNo = $this->order_no ?: $this->generateOrderNo();

        $attrs = array_merge($validated, [
            'order_no' => $orderNo,
            'total_amount' => number_format($total, 2, '.', ''),
        ]);

        if ($this->orderId) {
            $order = Order::findOrFail($this->orderId);
            $order->update($attrs);
        } else {
            $order = Order::create($attrs);
        }

        if ($this->orderId) {
            ActivityLogger::updated($order, 'order', $order->order_no);
        } else {
            ActivityLogger::created($order, 'order', $order->order_no);
        }

        // 同步明细
        $order->items()->delete();
        foreach ($this->items as $it) {
            if (($it['product_name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $order->items()->create([
                'product_id' => ! empty($it['product_id']) ? $it['product_id'] : null,
                'product_name' => $it['product_name'] ?? '',
                'spec' => $it['spec'] ?? null,
                'qty' => is_numeric($it['qty'] ?? null) ? $it['qty'] : 0,
                'unit' => $it['unit'] ?? null,
                'unit_price' => is_numeric($it['unit_price'] ?? null) ? $it['unit_price'] : 0,
                'subtotal' => $it['subtotal'] ?? 0,
                'remark' => $it['remark'] ?? null,
            ]);
        }

        session()->flash('notify', '已保存订单 ' . $orderNo);

        return redirect()->route('orders.index');
    }

    protected function generateOrderNo(): string
    {
        $prefix = $this->type === Order::TYPE_PURCHASE ? 'CG' : 'XS';
        $year = now()->year;
        // 取当年同类订单已用的最大序号 +1（而非 count()+1），避免删除订单后复用已用单号
        $maxSeq = Order::where('type', $this->type)
            ->whereYear('created_at', $year)
            ->whereNotNull('order_no')
            ->get(['order_no'])
            ->map(fn ($o) => (int) substr((string) strrchr($o->order_no, '-') ?: '0', 1))
            ->max() ?? 0;

        return sprintf('%s-%d-%04d', $prefix, $year, $maxSeq + 1);
    }

    /**
     * 由已保存的销售订单一键生成「送货单」，复制客户与明细并关联本订单。
     * - order_id 指回本订单，保存送货单时会自动把订单推进到「已发货」；
     * - 已存在由本订单生成的送货单时，直接跳转已有，避免重复。
     */
    public function generateDelivery(): ?Redirector
    {
        // 新建订单尚未落库时 orderId 为 null，不能拿 null 去生成路由（会抛 UrlGenerationException 500）。
        // 直接就地提示用户先保存订单。
        if (! $this->orderId) {
            $this->addError('orderId', '请先保存订单，再生成送货单。');

            return null;
        }

        $order = Order::with('items', 'customer')->findOrFail($this->orderId);

        $existing = Document::where('type', 'delivery')
            ->where('order_id', $this->orderId)
            ->first();
        if ($existing) {
            session()->flash('notify', '该订单已生成送货单：' . $existing->doc_no);

            return redirect()->route('documents.edit', $existing->id);
        }

        $items = [];
        foreach ($order->items as $it) {
            if (($it->product_name ?? '') === '' && ($it->qty ?? '') === '') {
                continue;
            }
            $items[] = [
                'name'   => $it->product_name,
                'spec'   => $it->spec,
                'qty'    => $it->qty,
                'unit'   => $it->unit,
                'remark' => $it->remark,
            ];
        }

        $docNo = $this->generateDeliveryDocNo();
        $doc = Document::create([
            'type'        => 'delivery',
            'doc_no'      => $docNo,
            'title'       => '送货单 ' . $docNo,
            'issued_date' => now()->format('Y-m-d'),
            'customer_id' => $order->customer_id,
            'order_id'    => $order->id,
            'data'        => [
                'customer_name'    => $order->customer?->name ?? '',
                'customer_address' => $order->customer?->shipping_address ?: $order->customer?->address ?? '',
                'receiver'         => '',
                'phone'            => $order->customer?->phone ?? '',
                'logistics'        => '',
                'shipper'          => '',
                'remark' => "1. 收货方应在收到货物后 24 小时内验收数量及外观，如有异议请当场提出并拍照留存。\n2. 签收后视为认可货物数量与外观完好，后续质量异议按合同条款处理。\n3. 货物所有权在买方全额付清款项前归供方所有。\n4. 因收货方原因导致货物损坏、丢失或延误，由收货方自行承担责任。",
                'items' => $items,
            ],
        ]);

        session()->flash('notify', '已根据订单生成送货单：' . $doc->doc_no);

        return redirect()->route('documents.edit', $doc->id);
    }

    protected function generateDeliveryDocNo(): string
    {
        $meta = config('document_types.types.delivery', []);
        $prefix = $meta['prefix'] ?? 'S';
        $year = now()->year;
        // 取当年送货单已用的最大序号 +1（而非 count()+1），避免删除后复用已用单号
        $maxSeq = Document::where('type', 'delivery')
            ->whereYear('created_at', $year)
            ->whereNotNull('doc_no')
            ->get(['doc_no'])
            ->map(fn ($d) => (int) substr((string) strrchr($d->doc_no, '-') ?: '0', 1))
            ->max() ?? 0;

        return sprintf('%s-%d-%04d', $prefix, $year, $maxSeq + 1);
    }

    public function render(): View
    {
        $customers = Customer::orderBy('name')->get();
        $productOptions = Product::orderBy('name')->get(['id', 'name', 'code']);
        $documents = $this->orderId
            ? Document::where('order_id', $this->orderId)->orderByDesc('id')->get()
            : collect();

        // 来源文档：本订单由哪张报价单 / 送货单生成（订单关联文档）
        $sourceDoc = $this->orderId
            ? (Order::find($this->orderId)?->sourceDocument)
            : null;

        return view('livewire.orders.form', compact('customers', 'productOptions', 'documents', 'sourceDoc'));
    }
}
