<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Order;

/**
 * v5.10.0：业务流转「流程步骤条」纯查询工具（只读，不写库）。
 *
 * 固定 6 步：报价单 → 销售合同 → 销售订单 → 送货单 → 对账单 → 结款。
 * 每个步骤项：['key'=>..., 'label'=>..., 'state'=>'done'|'current'|'todo', 'url'=>?string]
 */
class FlowSteps
{
    /** 步骤固定顺序。 */
    public const ORDER = ['quotation', 'contract', 'order', 'delivery', 'statement', 'settled'];

    /** 步骤中文名。 */
    public const LABELS = [
        'quotation' => '报价单',
        'contract'  => '销售合同',
        'order'     => '销售订单',
        'delivery'  => '送货单',
        'statement' => '对账单',
        'settled'   => '结款',
    ];

    /**
     * 按单据类型给出流程步骤（采购等非销售流程返回空数组）。
     */
    public static function forDocument(Document $doc, ?Order $order = null): array
    {
        return match ($doc->type) {
            'quotation' => self::forQuotation($doc),
            'contract'  => self::forContract($doc),
            'delivery'  => self::forDelivery($doc, $order),
            'statement' => self::forStatement($doc),
            default     => [],
        };
    }

    /**
     * 按订单给出流程步骤（仅销售订单；采购单返回空数组）。
     */
    public static function forOrder(Order $order): array
    {
        if ($order->type !== Order::TYPE_SALE) {
            return [];
        }

        $steps = self::base();

        // 来源链：合同 → 报价单
        $source = $order->sourceDocument;
        if ($source && $source->type === 'contract') {
            $steps['contract']['state'] = 'done';
            $steps['contract']['url'] = route('documents.edit', $source->id);
            if ($source->quotation_id) {
                $quote = Document::find($source->quotation_id);
                if ($quote) {
                    $steps['quotation']['state'] = 'done';
                    $steps['quotation']['url'] = route('documents.edit', $quote->id);
                }
            }
        }

        $steps['order']['state'] = 'current';

        $delivery = $order->documents()->where('type', 'delivery')->orderByDesc('id')->first();
        if ($delivery) {
            $steps['delivery']['state'] = 'done';
            $steps['delivery']['url'] = route('documents.edit', $delivery->id);
        } elseif ($order->status !== Order::STATUS_DRAFT) {
            // 状态已推进（shipped 及以上）说明已发货；没有送货单记录时只标 done 不给链接。
            $steps['delivery']['state'] = 'done';
        }

        if (in_array($order->status, [Order::STATUS_RECONCILED, Order::STATUS_SETTLED], true)) {
            $steps['statement']['state'] = 'done';
            $statement = self::findStatementForOrder($order);
            if ($statement) {
                $steps['statement']['url'] = route('documents.edit', $statement->id);
            }
        }

        if ($order->status === Order::STATUS_SETTLED) {
            $steps['settled']['state'] = 'done';
        }

        return array_values($steps);
    }

    /**
     * 找到包含该订单号的「对账单」（订单号精确匹配，不做模糊 LIKE）。
     */
    public static function findStatementForOrder(Order $order): ?Document
    {
        if (blank($order->order_no)) {
            return null;
        }

        $query = Document::where('type', 'statement')
            ->when($order->customer_id, fn ($q) => $q->where('customer_id', $order->customer_id))
            ->orderByDesc('id');

        foreach ($query->limit(200)->get() as $statement) {
            $orderNos = collect($statement->data['items'] ?? [])->pluck('order_no')->filter()->all();
            foreach ($orderNos as $no) {
                if ((string) $no === (string) $order->order_no) {
                    return $statement;
                }
            }
        }

        return null;
    }

    /**
     * 6 步骨架：默认全为 todo 且无链接。
     *
     * @return array<string, array{key: string, label: string, state: string, url: ?string}>
     */
    private static function base(): array
    {
        $steps = [];
        foreach (self::ORDER as $key) {
            $steps[$key] = [
                'key'   => $key,
                'label' => self::LABELS[$key],
                'state' => 'todo',
                'url'   => null,
            ];
        }

        return $steps;
    }

    /** 报价单页：quotation=current，向后根据已生成的合同/订单/送货单/对账单/结款标记 done。 */
    private static function forQuotation(Document $doc): array
    {
        $steps = self::base();
        $steps['quotation']['state'] = 'current';

        $contract = Document::where('type', 'contract')->where('quotation_id', $doc->id)->first();
        if ($contract) {
            $steps['contract']['state'] = 'done';
            $steps['contract']['url'] = route('documents.edit', $contract->id);

            $order = Order::where('source_document_id', $contract->id)->first();
            if ($order) {
                self::applyOrderProgress($steps, $order);
            }
        }

        return array_values($steps);
    }

    /** 合同页：quotation=done（有关联报价单）、contract=current，向后按已生成订单推进。 */
    private static function forContract(Document $doc): array
    {
        $steps = self::base();

        if ($doc->quotation_id) {
            $quote = Document::find($doc->quotation_id);
            if ($quote) {
                $steps['quotation']['state'] = 'done';
                $steps['quotation']['url'] = route('documents.edit', $quote->id);
            }
        }

        $steps['contract']['state'] = 'current';

        $order = Order::where('source_document_id', $doc->id)->first();
        if ($order) {
            self::applyOrderProgress($steps, $order);
        }

        return array_values($steps);
    }

    /** 送货单页：delivery=current，按 order_id 反查订单并按来源链标 done。 */
    private static function forDelivery(Document $doc, ?Order $order = null): array
    {
        $steps = self::base();
        $steps['delivery']['state'] = 'current';

        $order ??= $doc->order_id ? Order::find($doc->order_id) : null;
        if ($order) {
            $steps['order']['state'] = 'done';
            $steps['order']['url'] = route('orders.edit', $order->id);

            $source = $order->sourceDocument;
            if ($source && $source->type === 'contract') {
                $steps['contract']['state'] = 'done';
                $steps['contract']['url'] = route('documents.edit', $source->id);
                if ($source->quotation_id) {
                    $quote = Document::find($source->quotation_id);
                    if ($quote) {
                        $steps['quotation']['state'] = 'done';
                        $steps['quotation']['url'] = route('documents.edit', $quote->id);
                    }
                }
            }

            if (in_array($order->status, [Order::STATUS_RECONCILED, Order::STATUS_SETTLED], true)) {
                $steps['statement']['state'] = 'done';
                $statement = self::findStatementForOrder($order);
                if ($statement) {
                    $steps['statement']['url'] = route('documents.edit', $statement->id);
                }
            }

            if ($order->status === Order::STATUS_SETTLED) {
                $steps['settled']['state'] = 'done';
            }
        }

        return array_values($steps);
    }

    /** 对账单页：statement=current，按 items 里的 order_no 反查销售订单标 done。 */
    private static function forStatement(Document $doc): array
    {
        $steps = self::base();
        $steps['statement']['state'] = 'current';

        $orderNos = collect($doc->data['items'] ?? [])->pluck('order_no')->filter()->unique()->values()->all();
        if (! empty($orderNos)) {
            $orders = Order::where('type', Order::TYPE_SALE)
                ->whereIn('order_no', $orderNos)
                ->orderByDesc('id')
                ->get();

            if ($orders->isNotEmpty()) {
                $first = $orders->first();
                $steps['order']['state'] = 'done';
                $steps['order']['url'] = route('orders.edit', $first->id);

                $source = $first->sourceDocument;
                if ($source && $source->type === 'contract') {
                    $steps['contract']['state'] = 'done';
                    $steps['contract']['url'] = route('documents.edit', $source->id);
                    if ($source->quotation_id) {
                        $quote = Document::find($source->quotation_id);
                        if ($quote) {
                            $steps['quotation']['state'] = 'done';
                            $steps['quotation']['url'] = route('documents.edit', $quote->id);
                        }
                    }
                }

                if ($orders->every(fn ($o) => $o->status === Order::STATUS_SETTLED)) {
                    $steps['settled']['state'] = 'done';
                }
            }
        }

        return array_values($steps);
    }

    /**
     * 在已经确定 quotation/contract 状态之后，把某订单及其后段进度标 done。
     *
     * @param  array<string, array{key: string, label: string, state: string, url: ?string}>  $steps
     */
    private static function applyOrderProgress(array &$steps, Order $order): void
    {
        $steps['order']['state'] = 'done';
        $steps['order']['url'] = route('orders.edit', $order->id);

        $delivery = $order->documents()->where('type', 'delivery')->orderByDesc('id')->first();
        if ($delivery) {
            $steps['delivery']['state'] = 'done';
            $steps['delivery']['url'] = route('documents.edit', $delivery->id);
        } elseif ($order->status !== Order::STATUS_DRAFT) {
            $steps['delivery']['state'] = 'done';
        }

        if (in_array($order->status, [Order::STATUS_RECONCILED, Order::STATUS_SETTLED], true)) {
            $steps['statement']['state'] = 'done';
            $statement = self::findStatementForOrder($order);
            if ($statement) {
                $steps['statement']['url'] = route('documents.edit', $statement->id);
            }
        }

        if ($order->status === Order::STATUS_SETTLED) {
            $steps['settled']['state'] = 'done';
        }
    }
}
