<?php

namespace App\Livewire;

use App\Models\Document;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class DocumentForm extends Component
{
    public ?string $type = null;
    public ?int $docId = null;

    public ?string $docNo = null;
    public string $title = '';
    public ?string $issuedDate = null;
    public ?string $validUntil = null;
    public array $data = [];

    public function mount(?string $type = null, ?int $id = null): void
    {
        if ($id) {
            $doc = Document::findOrFail($id);
            $this->docId = $id;
            $this->type = $doc->type;
            $this->docNo = $doc->doc_no;
            $this->title = $doc->title;
            $this->issuedDate = $doc->issued_date?->format('Y-m-d');
            $this->validUntil = $doc->valid_until?->format('Y-m-d');
            $this->data = $doc->data ?? [];
            return;
        }

        $this->type = $type;
        $this->issuedDate = now()->format('Y-m-d');

        // 各类型的默认值
        $this->data = match ($type) {
            'quotation' => ['currency' => '¥', 'payment' => '', 'remark' => '', 'items' => [$this->blankItem('quotation')]],
            'delivery'  => ['logistics' => '', 'shipper' => '', 'remark' => '', 'items' => [$this->blankItem('delivery')]],
            'contract'  => ['currency' => '¥', 'delivery_term' => '', 'payment' => '', 'quality' => '', 'breach' => '', 'dispute' => '', 'other_terms' => '', 'items' => [$this->blankItem('contract')]],
            default     => ['items' => [['name' => '']]],
        };
    }

    protected function blankItem(string $type): array
    {
        return match ($type) {
            'quotation' => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => ''],
            'delivery'  => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'remark' => ''],
            'contract'  => ['name' => '', 'spec' => '', 'qty' => '', 'price' => '', 'amount' => ''],
            default     => ['name' => ''],
        };
    }

    public function addItem(): void
    {
        $this->data['items'][] = $this->blankItem($this->type);
    }

    public function removeItem(int $index): void
    {
        unset($this->data['items'][$index]);
        $this->data['items'] = array_values($this->data['items']);
    }

    /**
     * 自动核算明细金额与合计（报价单 / 合同）。
     */
    protected function computeTotals(): void
    {
        if (! in_array($this->type, ['quotation', 'contract'])) {
            return;
        }
        $total = 0;
        $items = $this->data['items'] ?? [];
        foreach ($items as $i => $it) {
            $qty = is_numeric($it['qty'] ?? null) ? (float) $it['qty'] : 0;
            $price = is_numeric($it['price'] ?? null) ? (float) $it['price'] : 0;
            $amount = $qty * $price;
            $items[$i]['amount'] = number_format($amount, 2, '.', '');
            $total += $amount;
        }
        $this->data['items'] = $items;
        $this->data['total'] = number_format($total, 2, '.', '');
    }

    protected function generateDocNo(): string
    {
        $meta = config("document_types.types.{$this->type}", []);
        $prefix = $meta['prefix'] ?? 'D';
        $year = now()->year;
        $count = Document::where('type', $this->type)
            ->whereYear('created_at', $year)
            ->count() + 1;

        return sprintf('%s-%d-%04d', $prefix, $year, $count);
    }

    protected function persist(): Document
    {
        $this->computeTotals();

        $docNo = $this->docNo ?: $this->generateDocNo();
        $meta = config("document_types.types.{$this->type}", []);
        $title = $this->title ?: ($meta['label'] ?? $this->type) . ' ' . $docNo;

        $attrs = [
            'type'        => $this->type,
            'doc_no'      => $docNo,
            'title'       => $title,
            'issued_date' => $this->issuedDate,
            'valid_until' => $this->validUntil ?: null,
            'data'        => $this->data,
        ];

        if ($this->docId) {
            $doc = Document::findOrFail($this->docId);
            $doc->update($attrs);

            return $doc;
        }

        return Document::create($attrs);
    }

    public function save(): Redirector
    {
        $doc = $this->persist();
        session()->flash('notify', '已保存：' . $doc->doc_no);

        return redirect()->route('documents.index');
    }

    public function saveAndPrint(): Redirector
    {
        $doc = $this->persist();
        session()->flash('notify', '已保存：' . $doc->doc_no);

        return redirect()->route('documents.print', $doc->id);
    }

    public function render(): View
    {
        $meta = config("document_types.types.{$this->type}", []);

        return view('livewire.documents.form', [
            'meta' => $meta,
        ]);
    }
}
