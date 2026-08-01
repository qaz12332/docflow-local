<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $table = 'documents';

    protected $fillable = [
        'type', 'doc_no', 'customer_id', 'order_id', 'quotation_id', 'title',
        'issued_date', 'valid_until', 'status', 'data', 'pdf_path', 'created_by',
    ];

    protected $casts = [
        'data'        => 'array',
        'issued_date' => 'date',
        'valid_until' => 'date',
    ];

    /**
     * 该文件类型的元数据（标签、印章、打印视图等）。
     */
    public function typeMeta(): array
    {
        return config("document_types.types.{$this->type}", []);
    }

    /**
     * 类型中文标签。
     */
    public function typeLabel(): string
    {
        return $this->typeMeta()['label'] ?? $this->type;
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * 合同关联的报价单（contract.quotation_id → documents.id）。仅合同使用。
     */
    public function quotation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Document::class, 'quotation_id');
    }

    /**
     * 由本文档生成的订单（报价单/送货单 → 销售订单）。
     */
    public function generatedOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Order::class, 'source_document_id');
    }
}
