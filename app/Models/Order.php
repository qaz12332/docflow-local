<?php

namespace App\Models;

use App\Models\Inventory;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_no', 'customer_order_no', 'customer_id', 'source_document_id', 'type', 'status',
        'order_date', 'customer_order_date', 'delivery_date', 'reconcile_date', 'settle_date',
        'total_amount', 'currency', 'remark',
    ];

    protected $casts = [
        'order_date' => 'date',
        'customer_order_date' => 'date',
        'delivery_date' => 'date',
        'reconcile_date' => 'date',
        'settle_date' => 'date',
        'total_amount' => 'decimal:2',
    ];

    public const TYPE_SALE = 'sale';
    public const TYPE_PURCHASE = 'purchase';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_RECONCILED = 'reconciled';
    public const STATUS_SETTLED = 'settled';

    public static function statusLabel(string $status): string
    {
        return [
            self::STATUS_DRAFT => '草稿',
            self::STATUS_SHIPPED => '已发货',
            self::STATUS_RECONCILED => '已对账',
            self::STATUS_SETTLED => '已结款',
        ][$status] ?? $status;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * 来源文档：本订单是由哪张报价单 / 送货单生成的（订单关联文档，先有报价才有订单）。
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function salesRecords(): HasMany
    {
        return $this->hasMany(SalesRecord::class);
    }

    public function purchaseRecords(): HasMany
    {
        return $this->hasMany(PurchaseRecord::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * v5.9.0：按本订单生成一张「送货单」文档（只落库，不处理 redirect / 提示 / 幂等）。
     *
     * 供 OrderForm::generateDelivery()（订单详情页）与 Orders::generateDelivery()（订单列表
     * 「🚚 送货」）共用同一套字段口径，避免两处创建逻辑漂移。
     */
    public function createDeliveryDocument(): Document
    {
        $this->loadMissing('items', 'customer');

        $items = [];
        foreach ($this->items as $it) {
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

        $docNo = static::nextDeliveryDocNo();

        return Document::create([
            'type'        => 'delivery',
            'doc_no'      => $docNo,
            'title'       => '送货单 ' . $docNo,
            'issued_date' => now()->format('Y-m-d'),
            'customer_id' => $this->customer_id,
            'order_id'    => $this->id,
            'data'        => [
                'customer_name'    => $this->customer?->name ?? '',
                'customer_address' => $this->customer?->shipping_address ?: $this->customer?->address ?? '',
                'receiver'         => '',
                'phone'            => $this->customer?->phone ?? '',
                'logistics'        => '',
                'shipper'          => '',
                'remark' => "1. 收货方应在收到货物后 24 小时内验收数量及外观，如有异议请当场提出并拍照留存。\n2. 签收后视为认可货物数量与外观完好，后续质量异议按合同条款处理。\n3. 货物所有权在买方全额付清款项前归供方所有。\n4. 因收货方原因导致货物损坏、丢失或延误，由收货方自行承担责任。",
                'items' => $items,
            ],
        ]);
    }

    /**
     * v5.9.0：计算下一个送货单号（当年最大序号 +1，避免删除后复用已用单号）。
     */
    public static function nextDeliveryDocNo(): string
    {
        $meta = config('document_types.types.delivery', []);
        $prefix = $meta['prefix'] ?? 'S';
        $year = now()->year;

        $maxSeq = Document::where('type', 'delivery')
            ->whereYear('created_at', $year)
            ->whereNotNull('doc_no')
            ->get(['doc_no'])
            ->map(fn ($d) => (int) substr((string) strrchr($d->doc_no, '-') ?: '0', 1))
            ->max() ?? 0;

        return sprintf('%s-%d-%04d', $prefix, $year, $maxSeq + 1);
    }

    /**
     * 结款入账：把本订单（状态须为「已结款」）产生的收入 / 采购记录写入记账模块。
     * - 销售：按 order_id 去重生成 SalesRecord；
     * - 采购：按 order_item_id 去重逐行生成 PurchaseRecord，并联动库存入库；
     * - 仅当记录为本次新建时才累加库存，撤销结款→重新结款不会重复入库。
     * 幂等：重复调用不会产生重复记账；非「已结款」状态直接跳过。
     */
    public function postToLedger(): void
    {
        if ($this->status !== self::STATUS_SETTLED) {
            return;
        }

        if ($this->type === self::TYPE_SALE) {
            SalesRecord::firstOrCreate(
                ['order_id' => $this->id],
                [
                    'record_date' => $this->settle_date ?? now(),
                    'customer_id' => $this->customer_id,
                    'amount'      => $this->total_amount,
                    'remark'      => '订单 ' . $this->order_no . ' 结款自动入账',
                ]
            );

            return;
        }

        if ($this->type === self::TYPE_PURCHASE) {
            $supplier = $this->customer?->name ?? '';
            foreach ($this->items as $item) {
                $rec = PurchaseRecord::firstOrCreate(
                    ['order_item_id' => $item->id],
                    [
                        'order_id'     => $this->id,
                        'category'     => PurchaseRecord::CATEGORY_RAW_MATERIAL,
                        'record_date'  => $this->settle_date ?? now(),
                        'supplier'     => $supplier,
                        'product_name' => $item->product_name,
                        'qty'          => $item->qty,
                        'unit'         => $item->unit,
                        'unit_price'   => $item->unit_price,
                        'total'        => $item->subtotal,
                        'remark'       => '采购订单 ' . $this->order_no . ' 结款自动入账',
                        // v5.8.0：采购单结款入账显式标记为联动库存，与原材料入库口径一致。
                        'affects_inventory' => true,
                    ]
                );
                // 仅当采购记录为本次新建时才入库，避免「撤销结款→重新结款」重复累加库存。
                // 明细未填产品名时跳过入库：Inventory 以 product_name 为业务主键，
                // 空名会建出一条无法识别、无法领料、也无法与任何采购对应的空白库存行。
                if ($rec->wasRecentlyCreated && ! blank($item->product_name)) {
                    $inv = Inventory::firstOrNew(['product_name' => $item->product_name]);
                    $inv->qty = (float) $inv->qty + (float) $item->qty;
                    $inv->unit = $item->unit ?: $inv->unit;
                    $inv->last_updated = now();
                    $inv->save();
                }
            }
        }
    }

    /**
     * 反向冲账：把本订单「已结款」时写入记账模块的收入 / 采购记录撤销，并回减库存。
     * 与 postToLedger 对称 —— 由 Orders::revoke() 在订单由「已结款」退回时调用，
     * 保证账目与订单状态一致（不出现「订单已退回但账上仍有这笔收入/库存」的账实不符）。
     * - 销售：删除该 order_id 的 SalesRecord；
     * - 采购：按 order_id 删除 PurchaseRecord，并按明细回减库存（防止负库存，最少置 0）。
     */
    public function reverseFromLedger(): void
    {
        if ($this->type === self::TYPE_SALE) {
            SalesRecord::where('order_id', $this->id)->delete();

            return;
        }

        if ($this->type === self::TYPE_PURCHASE) {
            foreach ($this->items as $item) {
                // 只回减「本订单当前仍在账上的采购记录」对应的库存。
                // 若用户已在记账页手工删除了该笔支出，Ledger::deleteExpense 早就把库存减过一次了；
                // 这里再减一次就是重复扣减（库存凭空少一份）。以 PurchaseRecord 是否存在作为
                // 「这笔入库是否仍然有效」的唯一判据，与 postToLedger 的 wasRecentlyCreated 对称。
                if (! PurchaseRecord::where('order_item_id', $item->id)->exists()) {
                    continue;
                }
                $inv = Inventory::where('product_name', $item->product_name)->first();
                if ($inv) {
                    $inv->qty = max(0, (float) $inv->qty - (float) $item->qty);
                    $inv->last_updated = now();
                    $inv->save();
                }
            }
            PurchaseRecord::where('order_id', $this->id)->delete();
        }
    }
}
