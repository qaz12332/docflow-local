<?php

namespace App\Livewire;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\Product;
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

    // 打印微调设置（纸张尺寸 / 页边距 / 页眉样式 / 联系项 / 自定义标语），随文档 data.print 持久化
    public array $printSettings = [];

    // 关联客户（从客户库选择后自动带出信息并写入 documents.customer_id）
    public $selectedCustomerId = '';

    // 关联订单（销售类文档：报价/送货/合同，选中后带出客户 + 明细）
    public $selectedOrderId = '';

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
            $this->selectedCustomerId = $doc->customer_id ?: '';
            $this->selectedOrderId = $doc->order_id ?: '';
            $this->initPrintSettings();
            return;
        }

        $this->type = $type;
        $this->issuedDate = now()->format('Y-m-d');
        $company = CompanySetting::current();

        // 各类型的默认值
        $this->data = match ($type) {
            'quotation' => ['currency' => '¥', 'payment' => '', 'remark' => '', 'items' => [$this->blankItem('quotation')]],
            'delivery'  => ['logistics' => '', 'shipper' => '', 'remark' => '', 'items' => [$this->blankItem('delivery')]],
            'contract'  => ['currency' => '¥', 'delivery_term' => '', 'payment' => '', 'quality' => '', 'breach' => '', 'dispute' => '', 'other_terms' => '', 'items' => [$this->blankItem('contract')]],
            'statement' => [
                'period_start' => now()->startOfMonth()->format('Y-m-d'),
                'period_end'   => now()->endOfMonth()->format('Y-m-d'),
                'doc_date'     => now()->format('Y-m-d'),
                'customer_name' => '', 'customer_address' => '', 'customer_contact' => '', 'customer_phone' => '',
                'opening' => '0.00', 'payment_made' => '0.00',
                'remark' => "1. 发票未税金额必须与账单未税金额一致，如有偏差可能导致退票。\n2. 如有异议请于收到对账单后5个工作日内提出，逾期视为确认。",
                'items' => [$this->blankItem('statement')],
            ],
            'manual' => [
                'file_no' => '', 'version' => 'A', 'effective_date' => now()->format('Y-m-d'),
                'prod_cn' => '', 'prod_en' => '',
                'intro' => "（产品简介：工艺适用方式、镀层特性与典型用途）",
                'features' => "（镀层特点：密度、硬度、pH 稳定性等关键指标）",
                'conditions' => [$this->blankItem('conditions')],
                'startup_materials' => [$this->blankItem('startup_materials')],
                'replenish_materials' => [$this->blankItem('replenish_materials')],
                'equipment' => "（设备要求：槽体、阳极、通风、加热、搅拌、过滤、整流等）",
                'bath_steps' => "（建浴步骤）",
                'maintenance' => "（药液补充及维护）",
                'packaging' => [$this->blankItem('packaging')],
                'storage' => "（存储和处理）",
                'troubleshooting' => "（异常处理）",
                'tech_support' => "请联系优镀表面技术工程师，以获取专业技术支持。",
            ],
            'msds' => [
                'file_no' => '', 'version' => 'A', 'effective_date' => now()->format('Y-m-d'),
                'prod_cn' => '', 'prod_en' => '',
                'msds_items' => [
                    ['item' => '物品名称', 'content' => ''],
                    ['item' => '英文名称', 'content' => ''],
                    ['item' => '其他名称', 'content' => '—'],
                    ['item' => '建议用途', 'content' => ''],
                    ['item' => '制造商', 'content' => $company?->company_name ?? ''],
                    ['item' => '公司地址', 'content' => $company?->address ?? ''],
                    ['item' => '联系电话', 'content' => $company?->phone ?? ''],
                    ['item' => '紧急联络电话', 'content' => $company?->phone ?? ''],
                ],
                'hazard_class' => "（物品危害分类，例如：金属腐蚀物第1级、急毒性物质（吞食）第4级…）",
                'signal_word' => '危险', 'symbol' => '（象征符号，例如：腐蚀）',
                'hazard_msgs' => "（危害警告讯息，逐条列出）",
                'precautions' => "（危害防范措施）",
                'components' => [$this->blankItem('components')],
                'first_aid' => "（急救措施：吸入 / 皮肤接触 / 眼睛接触 / 食入）",
                'fire' => "（灭火措施）",
                'spill' => "（泄漏处理方法）",
                'handling' => "（安全处置与储存方法）",
                'exposure' => "（暴露预防措施）",
                'physchem' => [$this->blankItem('physchem')],
                'stability' => "（安定性及反应性）",
                'toxicity' => "（毒性资料）",
                'eco' => "（生态资料）",
                'disposal' => "（废弃处置方法）",
                'transport_class' => '', 'transport_pkg' => '', 'transport_marine' => '否', 'transport_note' => '',
                'regulatory' => "（法规资料，逐条列出）",
                'references' => "（参考文献）",
            ],
            'purchase' => [
                'doc_date'       => now()->format('Y-m-d'),
                'delivery_date'  => '',
                'payment_terms'  => '（付款条件：如月结 30 天 / 货到付款）',
                'supplier_name' => '', 'supplier_address' => '', 'supplier_contact' => '', 'supplier_phone' => '',
                'remark' => '',
                'items' => [$this->blankItem('purchase')],
            ],
            default => ['items' => [['name' => '']]],
        };
        $this->initPrintSettings();
    }

    /**
     * 初始化打印微调默认值，并与已有文档的 data.print 合并。
     */
    protected function initPrintSettings(): void
    {
        $this->printSettings = array_merge([
            'paper_size'    => 'A4',
            'margin'        => 'standard',
            'header_style'  => 'standard',
            'header_fields' => ['address', 'phone', 'tax', 'bank', 'account'],
            'header_note'   => '',
        ], $this->data['print'] ?? []);
    }

    /**
     * 依「表键」返回空白行。quotation/delivery/contract/statement 共用 'items' 键。
     */
    protected function blankItem(string $key): array
    {
        return match ($key) {
            'conditions'          => ['project' => '', 'range' => '', 'standard' => ''],
            'startup_materials'   => ['name' => '', 'amount' => '', 'shelf' => ''],
            'replenish_materials' => ['name' => '', 'amount' => '', 'shelf' => ''],
            'packaging'           => ['name' => '', 'spec' => ''],
            'msds_items'          => ['item' => '', 'content' => ''],
            'components'          => ['name' => '', 'syn' => '', 'conc' => '', 'cas' => ''],
            'physchem'            => ['item' => '', 'value' => ''],
            'purchase'           => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => '', 'remark' => ''],
            default => match ($this->type) {
                'quotation' => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => ''],
                'delivery'  => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'remark' => ''],
                'contract'  => ['name' => '', 'spec' => '', 'qty' => '', 'price' => '', 'amount' => ''],
                'statement' => ['order_date' => '', 'name' => '', 'order_no' => '', 'ship_date' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => '', 'due_date' => '', 'remark' => ''],
                'purchase'  => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => '', 'remark' => ''],
                default     => ['name' => ''],
            },
        };
    }

    public function addItem(string $key = 'items'): void
    {
        if (! isset($this->data[$key])) {
            $this->data[$key] = [];
        }
        $this->data[$key][] = $this->blankItem($key);
    }

    public function removeItem(string $key, int $index): void
    {
        if (! isset($this->data[$key])) {
            return;
        }
        unset($this->data[$key][$index]);
        $this->data[$key] = array_values($this->data[$key]);
    }

    /**
     * 选择客户后，按文档类型把客户主数据自动带出到对应字段。
     * - quotation/delivery/statement：customer_name / customer_address（+ statement 的 contact/phone）
     * - contract：甲方 party_a_name / party_a_address / party_a_rep
     * 仅覆盖当前类型 data 中已存在的键，避免写入无关字段。
     */
    public function updatedSelectedCustomerId($value): void
    {
        if (! $value) {
            return;
        }
        $c = Customer::find($value);
        if (! $c) {
            return;
        }

        $maps = [
            'quotation' => ['customer_name' => 'name', 'customer_address' => 'address'],
            'delivery'  => ['customer_name' => 'name', 'customer_address' => 'address'],
            'statement' => [
                'customer_name'     => 'name',
                'customer_address'  => 'address',
                'customer_contact'  => 'contact_name',
                'customer_phone'    => 'phone',
            ],
            'contract'  => [
                'party_a_name'    => 'name',
                'party_a_address' => 'address',
                'party_a_rep'     => 'contact_name',
            ],
        ];

        $map = $maps[$this->type] ?? [];
        foreach ($map as $dataKey => $custKey) {
            if (array_key_exists($dataKey, $this->data)) {
                $this->data[$dataKey] = $c->{$custKey} ?? '';
            }
        }
    }

    /**
     * 选择订单后（仅销售类文档 quotation/delivery/contract）：
     * 自动带出客户（写入 selectedCustomerId 并触发客户字段填充）与订单明细。
     */
    public function updatedSelectedOrderId($value): void
    {
        if (! in_array($this->type, ['quotation', 'delivery', 'contract'])) {
            return;
        }
        if (! $value) {
            return;
        }
        $order = Order::with('items')->find($value);
        if (! $order) {
            return;
        }

        $this->selectedCustomerId = $order->customer_id ?: '';
        $this->updatedSelectedCustomerId($this->selectedCustomerId);

        $items = [];
        foreach ($order->items as $it) {
            if ($this->type === 'delivery') {
                $items[] = [
                    'name'   => $it->product_name,
                    'spec'   => $it->spec,
                    'qty'    => $it->qty,
                    'unit'   => $it->unit,
                    'remark' => $it->remark,
                ];
            } else {
                $items[] = [
                    'name'   => $it->product_name,
                    'spec'   => $it->spec,
                    'qty'    => $it->qty,
                    'unit'   => $it->unit,
                    'price'  => $it->unit_price,
                    'amount' => $it->subtotal,
                ];
            }
        }
        if (! empty($items)) {
            $this->data['items'] = $items;
        }
    }

    /**
     * 在某条明细行选中产品后，从该产品的主数据自动带出 名称/规格/单位/单价。
     * 仅覆盖当前类型明细行已存在的键（statement 无 spec 列、delivery 无 price 列，自动跳过对应字段）。
     */
    public function applyProduct(int $i, $pid = null): void
    {
        $items = $this->data['items'] ?? [];
        if (! isset($items[$i])) {
            return;
        }
        $pid = $pid ?: ($items[$i]['product_id'] ?? '');
        if (! $pid) {
            return;
        }
        $p = Product::find($pid);
        if (! $p) {
            return;
        }

        if (array_key_exists('name', $items[$i])) {
            $items[$i]['name'] = $p->name;
        }
        if (array_key_exists('spec', $items[$i])) {
            $items[$i]['spec'] = $p->spec ?? '';
        }
        if (array_key_exists('unit', $items[$i])) {
            $items[$i]['unit'] = $p->unit ?? '';
        }
        if (array_key_exists('price', $items[$i])) {
            $items[$i]['price'] = $p->price !== null ? (string) $p->price : '';
        }

        $this->data['items'] = $items;
    }

    /**
     * 自动核算明细金额与合计。
     * - quotation / contract：行金额 = 数量×单价，合计累加。
     * - statement：行金额 = 数量×单价(含税)；本月发生 = 累加；累计应付 = 期初 + 本月发生 - 本月付款；并生成大写金额。
     */
    protected function computeTotals(): void
    {
        $type = $this->type;

        if (in_array($type, ['quotation', 'contract', 'statement', 'purchase'])) {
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

            if ($type === 'statement') {
                $opening = is_numeric($this->data['opening'] ?? null) ? (float) $this->data['opening'] : 0;
                $paid = is_numeric($this->data['payment_made'] ?? null) ? (float) $this->data['payment_made'] : 0;
                $payable = $opening + $total - $paid;
                $this->data['period_amount'] = number_format($total, 2, '.', '');
                $this->data['total_payable'] = number_format($payable, 2, '.', '');
                $this->data['capital_cn'] = $this->amountToChinese($payable);
            } else {
                $this->data['total'] = number_format($total, 2, '.', '');
            }
        }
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
        $this->data['print'] = $this->printSettings;

        $docNo = $this->docNo ?: $this->generateDocNo();
        $meta = config("document_types.types.{$this->type}", []);
        $title = $this->title ?: ($meta['label'] ?? $this->type) . ' ' . $docNo;

        $attrs = [
            'type'        => $this->type,
            'doc_no'      => $docNo,
            'title'       => $title,
            'issued_date' => $this->issuedDate,
            'valid_until' => $this->validUntil ?: null,
            'customer_id' => $this->selectedCustomerId ?: null,
            'order_id'    => $this->selectedOrderId ?: null,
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
            'meta'            => $meta,
            'customerOptions' => Customer::orderBy('name')->get(['id', 'name', 'code']),
            'saleOrders'      => Order::where('type', Order::TYPE_SALE)->orderByDesc('id')->get(['id', 'order_no', 'customer_id']),
            'productOptions'  => Product::orderBy('name')->get(['id', 'name', 'code', 'spec', 'unit', 'price']),
        ]);
    }

    /**
     * 人民币金额转中文大写（用于对账单）。
     */
    protected function amountToChinese(float $number): string
    {
        $number = round($number, 2);
        if ($number < 0) {
            return '负' . $this->amountToChinese(-$number);
        }
        if ($number == 0) {
            return '零圆整';
        }

        $cnNums = ['零', '壹', '贰', '叁', '肆', '伍', '陆', '柒', '捌', '玖'];
        $cnIntUnits = ['', '拾', '佰', '仟'];
        $cnGroupUnits = ['', '万', '亿', '兆'];

        $intPart = (int) $number;
        $decPart = (int) round(($number - $intPart) * 100);

        $result = '';
        if ($intPart > 0) {
            $s = (string) $intPart;
            $len = strlen($s);
            $groups = [];
            for ($i = $len; $i > 0; $i -= 4) {
                $groups[] = substr($s, max(0, $i - 4), min(4, $i));
            }
            $groups = array_reverse($groups);
            $groupCount = count($groups);
            foreach ($groups as $gi => $groupStr) {
                $groupCn = $this->groupToChinese($groupStr, $cnNums, $cnIntUnits);
                if ($groupCn !== '') {
                    $result .= $groupCn . $cnGroupUnits[$groupCount - 1 - $gi];
                } elseif ($gi < $groupCount - 1 && ! str_ends_with($result, '零')) {
                    $result .= '零';
                }
            }
            $result = rtrim($result, '零');
            if ($result === '') {
                $result = $cnNums[0];
            }
            $result .= '圆';
        }

        if ($decPart > 0) {
            $jiao = (int) ($decPart / 10);
            $fen = $decPart % 10;
            if ($jiao > 0) {
                $result .= $cnNums[$jiao] . '角';
            }
            if ($fen > 0) {
                $result .= $cnNums[$fen] . '分';
            }
        } else {
            $result .= '整';
        }

        return $result;
    }

    protected function groupToChinese(string $groupStr, array $cnNums, array $cnIntUnits): string
    {
        $len = strlen($groupStr);
        $out = '';
        $zero = false;
        for ($i = 0; $i < $len; $i++) {
            $d = (int) $groupStr[$i];
            $unit = $cnIntUnits[$len - 1 - $i];
            if ($d == 0) {
                $zero = true;
            } else {
                if ($zero) {
                    $out .= $cnNums[0];
                    $zero = false;
                }
                $out .= $cnNums[$d] . $unit;
            }
        }

        return $out;
    }
}
