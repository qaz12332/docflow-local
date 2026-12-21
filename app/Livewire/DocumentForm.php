<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\BrandAsset;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\Product;
use App\Services\BrandAssetService;
use App\Support\ActivityLogger;
use App\Support\FlowSteps;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class DocumentForm extends Component
{
    public ?string $type = null;
    public ?int $docId = null;

    /** v5.10.0：是否来自手机端 /m 开单页（保存后跳回 mobile.documents.edit）。 */
    public bool $mobile = false;

    public ?string $docNo = null;
    public string $title = '';
    public ?string $issuedDate = null;
    public ?string $validUntil = null;
    public array $data = [];

    /**
     * 销售合同默认法律条款（手工新建合同 与「报价单一键生成合同」共用同一份默认文案）。
     */
    public const DEFAULT_LEGAL_CLAUSES = "一、质量保证\n" .
        "1. 供方保证所提供产品符合国家相关标准及双方确认的技术规格。\n" .
        "2. 需方应在收到货物后 7 个工作日内书面提出质量异议，逾期视为验收合格。\n\n" .
        "二、违约责任\n" .
        "1. 需方逾期付款的，每逾期一日按未付金额的 0.05% 支付违约金；逾期超过 30 日，供方有权解除合同并要求赔偿损失。\n" .
        "2. 供方逾期交货的，每逾期一日按合同总金额的 0.05% 支付违约金；因不可抗力导致的延期除外。\n\n" .
        "三、争议解决\n" .
        "1. 本合同履行过程中发生争议的，双方应友好协商解决。\n" .
        "2. 协商不成的，任何一方均可向供方所在地人民法院提起诉讼。\n\n" .
        "四、其他约定\n" .
        "1. 本合同一式两份，供需双方各执一份，具有同等法律效力。\n" .
        "2. 本合同自双方签字/盖章之日起生效。\n" .
        "3. 未尽事宜由双方另行签订补充协议，补充协议与本合同具有同等效力。";

    /**
     * 本次用章：'auto'（沿用该类默认章 / 历史回退）、'none'（不加章）、'id:<int>'（指定版本）。
     * 保存时由 persist() 固化为 data.seal 快照，打印侧只读快照。
     */
    public string $sealChoice = 'auto';

    /** 历史单据（无 data.seal）标记：未被用户主动改选前，persist 不写入快照，保持旧盖章行为。 */
    public bool $sealLegacy = false;

    /** 编辑时回读的原始快照（含无法映射到下拉的历史快照），用于原样保留。 */
    public array $sealOriginal = [];

    // 打印微调设置（纸张尺寸 / 页边距 / 页眉样式 / 联系项 / 自定义标语），随文档 data.print 持久化
    public array $printSettings = [];

    // 关联客户（从客户库选择后自动带出信息并写入 documents.customer_id）
    public $selectedCustomerId = '';

    // 关联订单（销售类文档：送货/合同，选中后带出客户 + 明细）
    public $selectedOrderId = '';

    // 关联报价单（合同页专用，选中后带出甲方信息 + 明细）
    public $selectedQuotationId = '';

    // 关联产品（说明书/SDS：选中后自动带出产品代码到文件编号、以及产品名称）
    public $selectedProductId = '';

    public function mount(?string $type = null, ?int $id = null, bool $mobile = false): void
    {
        $this->mobile = $mobile;

        if ($id) {
            $doc = Document::findOrFail($id);
            $this->docId = $id;
            $this->type = $doc->type;
            $this->docNo = $doc->doc_no;
            $this->title = $doc->title;
            $this->issuedDate = $doc->issued_date?->format('Y-m-d');
            $this->validUntil = $doc->valid_until?->format('Y-m-d');
            $this->data = $doc->data ?? [];
            $this->initSealChoiceFromData();
            $this->selectedCustomerId = $doc->customer_id ?: '';
            // 合同的「关联报价单」存于独立的 quotation_id 列；送货单的 order_id 才是订单 id。
            if ($doc->type === 'contract') {
                $this->selectedQuotationId = $doc->quotation_id ?: '';
            } else {
                $this->selectedOrderId = $doc->order_id ?: '';
            }
            $this->initPrintSettings();
            return;
        }

        $this->type = $type;
        $this->issuedDate = now()->format('Y-m-d');
        $company = CompanySetting::current();
        // 白牌化：技术支持语读客户公司名称；未设置时用中性文案，绝不写死任何具体品牌。
        $companyName = trim((string) ($company?->company_name ?? ''));
        $techSupport = $companyName !== ''
            ? "请联系{$companyName}技术工程师，以获取专业技术支持。"
            : '请联系本公司技术工程师，以获取专业技术支持。';

        // 各类型的默认值（含业务常用预设）
        $this->data = match ($type) {
            'quotation' => [
                'currency'     => '¥',
                'payment'      => 'prepay_50',  // 预设：预付50%
                'payment_custom' => '',          // 自定义付款方式（当 payment=custom 时使用）
                // 客户字段键必须预先声明，否则 updatedSelectedCustomerId 的 array_key_exists 判断为假、自动带出被跳过（3.1 修复）
                'customer_name'   => '',
                'customer_address'=> '',
                'contact'         => '',
                'phone'           => '',
                'remark'       => "1. 以上报价含增值税 13%。\n2. 价格仅限本省交货，外省运费另计。\n3. 本报价单自双方签字/盖章确认后立即生效，有效期为 30 天。\n4. 付款方式见上方条款，逾期未付供方有权暂停发货。",
                'items'        => [$this->blankItem('quotation')],
            ],
            'delivery'  => [
                'logistics'    => '',
                'shipper'      => '',
                // 客户字段键必须先声明，否则 updatedSelectedCustomerId 的 array_key_exists 判断为假、自动带出被跳过（与报价单同款修复）
                'customer_name'   => '',
                'customer_address'=> '',
                'receiver'        => '',
                'phone'           => '',
                'remark'       => "1. 收货方应在收到货物后 24 小时内验收数量及外观，如有异议请当场提出并拍照留存。\n2. 签收后视为认可货物数量与外观完好，后续质量异议按合同条款处理。\n3. 货物所有权在买方全额付清款项前归供方所有。\n4. 因收货方原因导致货物损坏、丢失或延误，由收货方自行承担责任。",
                'items'        => [$this->blankItem('delivery')],
            ],
            'contract'  => [
                'currency'      => '¥',
                'delivery_term' => '',
                'payment'       => 'prepay_50',
                'payment_custom'=> '',
                // 甲方（客户）信息：与「选择客户」自动带出 / 手动填写共用，需先声明键
                'party_a_name'    => '',
                'party_a_address' => '',
                'party_a_rep'     => '',
                // 以下为固定法律条款模板（大部分情况无需修改）；与「报价单一键生成合同」共用常量
                'legal_clauses' => self::DEFAULT_LEGAL_CLAUSES,
                'items'         => [$this->blankItem('contract')],
            ],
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
                'tech_support' => $techSupport,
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
                // R6：新建采购单自动带出可配置的免责条款（已有订单备注不被覆盖）
                'remark' => $this->defaultDisclaimer(),
                'items' => [$this->blankItem('purchase')],
            ],
            default => ['items' => [['name' => '']]],
        };
        $this->initPrintSettings();

        // 新单据默认选中该类当前默认章（无默认章时保持 auto → 打印回退 config 旧路径）
        $defaultSeal = $this->defaultSealAsset();
        if ($defaultSeal) {
            $this->sealChoice = 'id:' . $defaultSeal->id;
        }

        // 从客户页「一键开单」带入客户，并自动填充抬头/联系方式
        $customerId = request()->query('customer');
        if ($customerId) {
            $this->selectedCustomerId = $customerId;
            $this->updatedSelectedCustomerId($customerId);

            // 客户页「＋ 新建采购订单」：用户明确按所点击客户作为本次供应商抬头，
            // 故只在此入口（带 customer 参数 + purchase 类型）把客户资料预填进供应商字段。
            // 无参数 / 其他单据类型 / 客户不存在时均保持空白；保存、账目、库存逻辑一律不动。
            if ($this->type === 'purchase') {
                $customer = Customer::find($customerId);
                if ($customer) {
                    $this->data['supplier_name'] = $customer->name ?? '';
                    $this->data['supplier_contact'] = $customer->contact_name ?? '';
                    $this->data['supplier_phone'] = $customer->phone ?? '';
                    $this->data['supplier_address'] = $customer->address ?? '';
                }
            }
        }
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
     * 采购订单免责条款：兼容读取历史 DB 值，空值回退 config 出厂默认模板。
     * 设置页入口已移除；新建订单在表单内直接编辑 data.remark，保存后只影响当前订单。
     */
    protected function defaultDisclaimer(): string
    {
        $setting = CompanySetting::current();
        $value = $setting?->disclaimer_purchase;

        return (string) ($value ?: config('disclaimer.purchase'));
    }

    /**
     * 当前单据类型对应的印章 kind（stamp=none / 未配置则返回 null）。
     */
    protected function sealKind(): ?string
    {
        $stamp = config("document_types.types.{$this->type}.stamp");

        return is_string($stamp) && $stamp !== '' && $stamp !== 'none'
            ? 'seal_' . $stamp
            : null;
    }

    /**
     * 取当前类型的默认章；无默认章或类型不涉及印章时返回 null。
     */
    protected function defaultSealAsset()
    {
        $kind = $this->sealKind();
        if ($kind === null) {
            return null;
        }

        return app(BrandAssetService::class)->default($kind);
    }

    /**
     * 编辑已有单据时，从 data.seal 回填用章选择。
     * 无快照（历史单据）保持 'auto' 并置 sealLegacy=true，persist 不写入快照，
     * 从而保证「历史单据盖章不随设置变更而改变」。
     */
    protected function initSealChoiceFromData(): void
    {
        $seal = $this->data['seal'] ?? null;
        if (! is_array($seal) || $seal === []) {
            $this->sealLegacy = true;

            return;
        }

        $this->sealOriginal = $seal;
        if (($seal['mode'] ?? null) === 'none') {
            $this->sealChoice = 'none';

            return;
        }
        if (($seal['asset_id'] ?? null) !== null) {
            $this->sealChoice = 'id:' . (int) $seal['asset_id'];

            return;
        }

        // 有快照但无法映射为可选项（如只存了 path）：原样保留，不改写。
        $this->sealChoice = 'auto';
        $this->sealLegacy = true;
    }

    /**
     * 把本次用章选择固化为 data.seal 快照（或删除快照以沿用 config 旧路径）。
     */
    protected function writeSealSnapshot(): void
    {
        $kind = $this->sealKind();

        // 不涉及印章的类型（manual/msds/return）不写快照，也不应残留旧快照。
        if ($kind === null) {
            unset($this->data['seal']);

            return;
        }

        if ($this->sealChoice === 'none') {
            $this->data['seal'] = ['mode' => 'none'];
            $this->sealLegacy = false;

            return;
        }

        if (str_starts_with($this->sealChoice, 'id:')) {
            $id = (int) substr($this->sealChoice, 3);
            // withTrashed：历史单据引用的章可能已被软删，但物理文件保留，快照必须原样可用。
            $asset = BrandAsset::withTrashed()->find($id);
            if ($asset && $asset->kind === $kind) {
                $this->data['seal'] = [
                    'asset_id' => $asset->id,
                    'path'     => $asset->file_path,
                    'kind'     => $asset->kind,
                    'label'    => $asset->label,
                ];
                $this->sealLegacy = false;

                return;
            }
            // 指定资产失效：退回原快照/旧路径，绝不静默改盖别的章。
        }

        if ($this->sealLegacy) {
            if ($this->sealOriginal !== []) {
                $this->data['seal'] = $this->sealOriginal;
            } else {
                unset($this->data['seal']);
            }

            return;
        }

        $default = app(BrandAssetService::class)->default($kind);
        if ($default) {
            $this->data['seal'] = [
                'asset_id' => $default->id,
                'path'     => $default->file_path,
                'kind'     => $default->kind,
                'label'    => $default->label,
            ];
        } else {
            // 无默认章：不写快照，打印侧回退 config 旧路径（与旧版行为逐字一致）。
            unset($this->data['seal']);
        }
    }

    /**
     * 页眉联系信息的当前显示项（供表单视图渲染勾选态）。
     *
     * 之所以放在组件里而不是视图里用 `@php` 块计算：Blade 的 storePhpBlocks() 用非贪婪正则
     * /(?<!@)@php(.*?)@endphp/s 配对，视图里只要留有一个 `@php … @endphp` 块，
     * 日后任何人在它上方写行内 `@php(...)` 都会与该块的结束标记错配、把中间几十行整段吞掉，
     * 导致整页 Undefined variable 崩溃。把计算收敛到组件方法可从根上消除该编译陷阱。
     *
     * mount() 时 initPrintSettings() 已用 array_merge 写入默认值，这里的 `??` 仅作兜底
     * （例如属性被外部重置为空数组的极端场景）。
     *
     * @return array<int, string> 形如 ['address', 'phone', 'tax', 'bank', 'account']
     */
    public function headerFields(): array
    {
        return $this->printSettings['header_fields'] ?? ['address', 'phone', 'tax', 'bank', 'account'];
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
            'quotation' => ['customer_name' => 'name', 'customer_address' => 'address', 'contact' => 'contact_name', 'phone' => 'phone'],
            'delivery'  => [
                'customer_name'    => 'name',
                'customer_address' => fn($c) => $c->shipping_address ?: $c->address,
            ],
            'statement' => [
                'customer_name'     => 'name',
                'customer_address'  => fn($c) => $c->shipping_address ?: $c->address,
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
                $val = is_callable($custKey) ? $custKey($c) : ($c->{$custKey} ?? '');
                $this->data[$dataKey] = $val;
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
     * 选择报价单后（仅合同）：自动带出甲方（客户）信息与明细。
     * 同时回写 selectedCustomerId，使「选择客户」下拉保持与报价单一致。
     */
    public function updatedSelectedQuotationId($value): void
    {
        if ($this->type !== 'contract') {
            return;
        }
        if (! $value) {
            return;
        }
        $quote = Document::find($value);
        if (! $quote) {
            return;
        }

        $this->selectedCustomerId = $quote->customer_id ?: '';
        $this->updatedSelectedCustomerId($this->selectedCustomerId);

        $items = [];
        foreach (($quote->data['items'] ?? []) as $it) {
            if (($it['name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $items[] = [
                'name'   => $it['name'] ?? '',
                'spec'   => $it['spec'] ?? '',
                'qty'    => $it['qty'] ?? '',
                'price'  => $it['price'] ?? '',
                'amount' => $it['amount'] ?? '',
            ];
        }
        if (! empty($items)) {
            $this->data['items'] = $items;
        }
    }

    /**
     * 选择产品后（说明书/SDS）：把产品代码自动带出到「文件编号（产品代码）」框（即 doc_no），
     * 并自动带出产品名称（中文）。产品英文名维持手填（产品主数据暂无英文名段）。
     * 选产品不会清空已有明细/其它内容。
     */
    public function updatedSelectedProductId($value): void
    {
        if (! $value) {
            return;
        }
        $p = Product::find($value);
        if (! $p) {
            return;
        }

        $this->docNo = $p->code ?? '';
        if (array_key_exists('prod_cn', $this->data)) {
            $this->data['prod_cn'] = $p->name ?? '';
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
        return $this->generateDocNoForType($this->type);
    }

    /**
     * 按指定类型生成单号（与 generateDocNo 同规则；供「报价单一键生成合同」复用合同前缀）。
     */
    protected function generateDocNoForType(?string $type): string
    {
        $meta = config("document_types.types.{$type}", []);
        $prefix = $meta['prefix'] ?? 'D';
        $year = now()->year;
        // 取当年同类单据已用的最大序号 +1，而非 count()+1：
        // 删除记录后 count 会回退，count()+1 会复用已用过的单号造成混淆。
        $maxSeq = Document::where('type', $type)
            ->whereYear('created_at', $year)
            ->whereNotNull('doc_no')
            ->get(['doc_no'])
            ->map(fn ($d) => (int) substr((string) strrchr($d->doc_no, '-') ?: '0', 1))
            ->max() ?? 0;

        return sprintf('%s-%d-%04d', $prefix, $year, $maxSeq + 1);
    }

    protected function persist(): Document
    {
        $this->computeTotals();
        $this->data['print'] = $this->printSettings;
        // R3：把本次用章固化进 data.seal 快照，打印侧只读快照不受后续设置变更影响。
        $this->writeSealSnapshot();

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
            // 合同：order_id 留空，关联报价单写入独立的 quotation_id（order_id 外键指向 orders，不能存报价单 id）
            'order_id'    => $this->type === 'contract' ? null : ($this->selectedOrderId ?: null),
            'quotation_id'=> $this->type === 'contract' ? ($this->selectedQuotationId ?: null) : null,
            'data'        => $this->data,
        ];

        if ($this->docId) {
            $doc = Document::findOrFail($this->docId);
            $doc->update($attrs);
        } else {
            $doc = Document::create($attrs);
        }

        // 送货单保存后，自动把关联的草稿销售订单推进到「已发货」，
        // 否则对账单（仅收 shipped）将永远拉不到该订单，流程断裂。
        // 仅推进 draft→shipped（幂等）；若已发货/对账/结款则不降级。
        if ($this->type === 'delivery') {
            $this->syncDeliveryToOrder($doc);
        }

        // 对账单保存后，把纳入明细的「已发货」订单推进到「已对账」，
        // 闭环「月底对账」流程；已对账/结款不降级，重复保存幂等。
        if ($this->type === 'statement') {
            $this->reconcileStatementOrders($doc);
        }

        return $doc;
    }

    /**
     * 送货单保存时联动关联订单：draft → shipped，并补填出货日期（仅当为空）。
     * 可逆：订单页「退回」按钮可逐级回退；仅作用于本送货单关联的草稿销售订单。
     */
    protected function syncDeliveryToOrder(Document $doc): void
    {
        if (! $this->selectedOrderId) {
            return;
        }
        $order = Order::where('type', Order::TYPE_SALE)
            ->where('id', $this->selectedOrderId)
            ->where('status', Order::STATUS_DRAFT)
            ->first();
        if (! $order) {
            return;
        }
        $order->status = Order::STATUS_SHIPPED;
        // 始终以送货单签发日作为出货日期（它才是真实发货日）；手动 advance 到已发货时填的 now() 会被此处覆盖
        $order->delivery_date = $doc->issued_date ?? now();
        $order->save();
    }

    /**
     * 对账单保存时联动：把明细中引用的「已发货」订单推进到「已对账」。
     * - 仅作用于本对账单 items 里的 order_no，且状态须为 shipped（幂等，不降级）；
     * - 因 generateStatementItems 仅拉 shipped 订单，故每张已发货订单只会被对账一次，
     *   不会在后续对账单中重复计入。
     */
    protected function reconcileStatementOrders(Document $doc): void
    {
        $orderNos = collect($this->data['items'] ?? [])
            ->pluck('order_no')
            ->filter()
            ->unique()
            ->all();

        if (empty($orderNos)) {
            return;
        }

        // 必须限定 type=sale：order_no 只在「同类型」内唯一，销售单与采购单可能撞号
        // （如都叫 XS-2026-0001 / 手工改号）。不加类型过滤会把同号的采购单一并推进对账，
        // 后续结款还会给它凭空入账并入库，属静默账实不符。
        Order::whereIn('order_no', $orderNos)
            ->where('type', Order::TYPE_SALE)
            ->where('status', Order::STATUS_SHIPPED)
            ->update(['status' => Order::STATUS_RECONCILED, 'reconcile_date' => now()]);
    }

    /**
     * 对账单「标记已结款」入口（按钮触发）：要求对账单已保存，再联动订单入账。
     */
    public function settleStatement(): ?Redirector
    {
        if ($this->type !== 'statement') {
            return null;
        }
        if (! $this->docId) {
            session()->flash('notify', '请先保存对账单，再标记结款');

            return null;
        }
        $doc = Document::findOrFail($this->docId);
        $settled = $this->settleStatementOrders($doc);

        if ($settled > 0) {
            ActivityLogger::log(ActivityLog::ACTION_UPDATE, 'document', $doc->id, $doc->doc_no, '对账单结款');

            // v5.10.0：结款成功跳订单列表（直接看到订单已结款并入账）。
            return redirect()->route('orders.index');
        }

        return null;
    }

    /**
     * 对账单「标记已结款」：把明细中引用的「已对账」订单推进到「已结款」并自动入账。
     * - 仅作用于本对账单 items 里的 order_no，且状态须为 reconciled（幂等，不降级）；
     * - 已结款订单不会被重复入账（postToLedger 按 order_id / order_item_id 去重）。
     */
    protected function settleStatementOrders(Document $doc): int
    {
        $orderNos = collect($this->data['items'] ?? [])
            ->pluck('order_no')
            ->filter()
            ->unique()
            ->all();

        if (empty($orderNos)) {
            session()->flash('notify', '对账单没有可结款的订单明细');

            return 0;
        }

        // 必须限定 type=sale：对账单结的是「客户欠我们的销售款」。
        // order_no 仅在同类型内唯一，若不过滤类型，同号的采购订单会被一并推进「已结款」，
        // 进而触发 postToLedger() 凭空写出 PurchaseRecord 并把原料入库 —— 成本与库存双重虚增。
        $orders = Order::with('items')
            ->whereIn('order_no', $orderNos)
            ->where('type', Order::TYPE_SALE)
            ->where('status', Order::STATUS_RECONCILED)
            ->get();

        if ($orders->isEmpty()) {
            session()->flash('notify', '没有可结款的订单（需先对账为「已对账」）');

            return 0;
        }

        foreach ($orders as $order) {
            $order->status = Order::STATUS_SETTLED;
            $order->settle_date = $order->settle_date ?? now();
            $order->save();
            $order->postToLedger();
        }

        session()->flash('notify', '已标记结款 ' . $orders->count() . ' 笔订单，并自动入账记账模块');

        return $orders->count();
    }

    /**
     * v5.10.0：保存后停留在「本单详情页」的地址（手机端 /m 走 mobile.documents.edit）。
     */
    protected function selfEditUrl(int $docId): string
    {
        if ($this->mobile && \Illuminate\Support\Facades\Route::has('mobile.documents.edit')) {
            return route('mobile.documents.edit', $docId);
        }

        return route('documents.edit', $docId);
    }

    public function save(): Redirector
    {
        $isNew = ! $this->docId;
        $doc = $this->persist();

        if ($isNew) {
            ActivityLogger::created($doc, 'document', $doc->doc_no);
        } else {
            ActivityLogger::updated($doc, 'document', $doc->doc_no);
        }

        session()->flash('notify', '已保存：' . $doc->doc_no);

        // v5.10.0：保存后留在本单详情页（不再跳回列表），页内可直接打印/继续流转。
        return redirect()->to($this->selfEditUrl($doc->id));
    }

    public function saveAndPrint(): Redirector
    {
        $isNew = ! $this->docId;
        $doc = $this->persist();

        if ($isNew) {
            ActivityLogger::created($doc, 'document', $doc->doc_no);
        } else {
            ActivityLogger::updated($doc, 'document', $doc->doc_no);
        }

        // v5.10.0：不再自动跳打印页；留在本单详情页并提示可点「打印 / 导出 PDF」在新窗口打印。
        session()->flash('notify', '已保存：' . $doc->doc_no . '（可点「打印 / 导出 PDF」在新窗口打印）');

        return redirect()->to($this->selfEditUrl($doc->id));
    }

    /**
     * v5.10.0：由已保存的报价单一键生成「销售合同（草稿）」。
     * - 复制报价单的甲方（客户）信息与标的明细；
     * - quotation_id 指回本报价单，便于反向追溯；
     * - 已存在由本报价单生成的合同时，直接跳转到已有合同，避免重复。
     */
    public function generateContractFromQuotation(): ?Redirector
    {
        if ($this->type !== 'quotation') {
            $this->addError('docId', '仅报价单可生成销售合同。');

            return null;
        }
        if (! $this->docId) {
            $this->addError('docId', '请先保存报价单，再生成销售合同。');

            return null;
        }

        // 先把表单上的当前内容落库，再据此生成合同（避免屏幕已改但未保存的内容丢失）。
        $quote = $this->persist()->load('customer');
        $this->docId = $quote->id;
        $this->docNo = $quote->doc_no;

        $existing = Document::where('type', 'contract')->where('quotation_id', $this->docId)->first();
        if ($existing) {
            session()->flash('notify', '该报价单已生成销售合同：' . $existing->doc_no);

            return redirect()->route('documents.edit', $existing->id);
        }

        $customer = $quote->customer;

        $items = [];
        foreach (($quote->data['items'] ?? []) as $it) {
            if (($it['name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $qty = is_numeric($it['qty'] ?? null) ? (float) $it['qty'] : 0;
            $price = is_numeric($it['price'] ?? null) ? (float) $it['price'] : 0;
            $amount = is_numeric($it['amount'] ?? null) ? (float) $it['amount'] : 0;
            if ($amount <= 0) {
                $amount = $qty * $price;
            }
            $items[] = [
                'name'   => $it['name'] ?? '',
                'spec'   => $it['spec'] ?? '',
                'qty'    => $it['qty'] ?? '',
                'unit'   => $it['unit'] ?? '',
                'price'  => $it['price'] ?? '',
                'amount' => number_format($amount, 2, '.', ''),
            ];
        }
        if (empty($items)) {
            $items = [$this->blankItem('contract')];
        }

        $total = 0;
        foreach ($items as $it) {
            $total += is_numeric($it['amount'] ?? null) ? (float) $it['amount'] : 0;
        }

        $docNo = $this->generateDocNoForType('contract');

        $data = [
            'currency'       => ($quote->data['currency'] ?? '') !== '' ? $quote->data['currency'] : '¥',
            'delivery_term'  => '',
            'payment'        => ($quote->data['payment'] ?? '') !== '' ? $quote->data['payment'] : 'prepay_50',
            'payment_custom' => $quote->data['payment_custom'] ?? '',
            'party_a_name'    => ($quote->data['customer_name'] ?? '') !== '' ? $quote->data['customer_name'] : ($customer?->name ?? ''),
            'party_a_address' => ($quote->data['customer_address'] ?? '') !== '' ? $quote->data['customer_address'] : ($customer?->address ?? ''),
            'party_a_rep'     => ($quote->data['contact'] ?? '') !== '' ? $quote->data['contact'] : ($customer?->contact_name ?? ''),
            'legal_clauses'  => self::DEFAULT_LEGAL_CLAUSES,
            'items'          => $items,
            'total'          => number_format($total, 2, '.', ''),
        ];

        $contract = Document::create([
            'type'         => 'contract',
            'doc_no'       => $docNo,
            'title'        => '销售合同 ' . $docNo,
            'issued_date'  => now()->format('Y-m-d'),
            'customer_id'  => $quote->customer_id ?: ($this->selectedCustomerId ?: null),
            'quotation_id' => $quote->id,
            'order_id'     => null,
            'data'         => $data,
        ]);

        session()->flash('notify', '已根据报价单生成销售合同：' . $contract->doc_no);

        return redirect()->route('documents.edit', $contract->id);
    }

    /**
     * 由已保存的销售合同一键生成「销售订单（草稿）」。
     * - 复制合同甲方（客户）与标的明细；
     * - source_document_id 指回本合同，便于反向追溯；
     * - 已存在由本合同生成的订单时，直接跳转到已有订单，避免重复。
     */
    public function generateOrderFromContract(): ?Redirector
    {
        // 合同尚未落库时 docId 为 null，不能拿 null 去生成路由（route('documents.edit', null)
        // 会抛 UrlGenerationException 500）。类型不匹配同理，就地提示即可。
        if ($this->type !== 'contract') {
            $this->addError('docId', '仅销售合同可生成销售订单。');

            return null;
        }
        if (! $this->docId) {
            $this->addError('docId', '请先保存合同，再生成销售订单。');

            return null;
        }

        // 先把表单上的当前内容落库，再据此生成订单。
        // 否则用户在屏幕上改了明细却没点保存就直接点「生成订单」，
        // 读到的是数据库里的旧值 —— 生成的订单与眼前看到的合同不一致，且这些编辑会被丢弃。
        $contract = $this->persist()->load('customer');
        $this->docId = $contract->id;
        $this->docNo = $contract->doc_no;

        $existing = Order::where('source_document_id', $this->docId)->first();
        if ($existing) {
            session()->flash('notify', '该合同已生成订单：' . $existing->order_no);

            return redirect()->route('orders.edit', $existing->id);
        }

        $items = [];
        foreach (($contract->data['items'] ?? []) as $it) {
            if (($it['name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $items[] = [
                'product_id'   => $it['product_id'] ?? null,
                'product_name' => $it['name'] ?? '',
                'spec'         => $it['spec'] ?? null,
                'qty'          => is_numeric($it['qty'] ?? null) ? $it['qty'] : 0,
                'unit'         => $it['unit'] ?? null,
                'unit_price'   => is_numeric($it['price'] ?? null) ? $it['price'] : 0,
                'subtotal'     => is_numeric($it['amount'] ?? null) ? $it['amount'] : 0,
                'remark'       => $it['remark'] ?? null,
            ];
        }

        $orderDate = $contract->issued_date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $order = Order::create([
            'order_no'           => $this->generateSaleOrderNo(),
            'customer_id'        => $contract->customer_id,
            'source_document_id' => $this->docId,
            'type'               => Order::TYPE_SALE,
            'status'             => Order::STATUS_DRAFT,
            'order_date'         => $orderDate,
            'delivery_date'      => null,
            'total_amount'       => number_format(collect($items)->sum('subtotal'), 2, '.', ''),
            'currency'           => '¥',
            'remark'             => '由合同 ' . $contract->doc_no . ' 生成',
        ]);
        $order->items()->createMany($items);

        session()->flash('notify', '已根据合同生成销售订单（草稿）：' . $order->order_no);

        return redirect()->route('orders.edit', $order->id);
    }

    /**
     * 由已保存的送货单一键生成「销售订单（已发货）」。
     * - 复制送货单客户与标的明细；
     * - source_document_id 指回本送货单，便于反向追溯；
     * - 送货单的 order_id 指向新生成的订单（送货单关联该订单，状态即「已发货」）；
     * - 出货日期取送货单出具日（它才是真实发货日）；
     * - 已存在由本送货单生成的订单时，直接跳转到已有订单，避免重复。
     */
    public function generateOrderFromDelivery(): ?Redirector
    {
        // 送货单尚未落库时 docId 为 null，不能拿 null 去生成路由（route('documents.edit', null)
        // 会抛 UrlGenerationException 500）。类型不匹配同理，就地提示即可。
        if ($this->type !== 'delivery') {
            $this->addError('docId', '仅送货单可生成销售订单。');

            return null;
        }
        if (! $this->docId) {
            $this->addError('docId', '请先保存送货单，再生成销售订单。');

            return null;
        }

        // 先把表单上的当前内容落库，再据此生成订单。
        // 否则用户在屏幕上改了明细/单价却没点保存就直接点「生成订单」，
        // 读到的是数据库里的旧值 —— 生成的订单与眼前看到的送货单不一致，且这些编辑会被丢弃。
        $delivery = $this->persist()->load('customer');
        $this->docId = $delivery->id;
        $this->docNo = $delivery->doc_no;

        // v5.9.0 服务端兜底：送货单已关联订单 → 不再重复建单，直接跳转到已关联订单。
        if ($delivery->order_id) {
            $linked = Order::find($delivery->order_id);
            if ($linked) {
                session()->flash('notify', '该送货单已关联订单：' . $linked->order_no . '，无需重复生成。');

                return redirect()->route('orders.edit', $linked->id);
            }
        }

        // 幂等：若本送货单已生成过订单，直接跳转，避免重复创建
        $existing = Order::where('source_document_id', $this->docId)->first();
        if ($existing) {
            session()->flash('notify', '该送货单已生成订单：' . $existing->order_no);

            return redirect()->route('orders.edit', $existing->id);
        }

        $items = [];
        foreach (($delivery->data['items'] ?? []) as $it) {
            if (($it['name'] ?? '') === '' && ($it['qty'] ?? '') === '') {
                continue;
            }
            $qty    = is_numeric($it['qty'] ?? null) ? (float) $it['qty'] : 0;
            $price  = is_numeric($it['price'] ?? null) ? (float) $it['price'] : 0;
            $amount = is_numeric($it['amount'] ?? null) ? (float) $it['amount'] : 0;
            // 金额优先用手填值；若未填金额则按 单价×数量 推算（与订单口径一致）
            $subtotal = $amount > 0 ? $amount : $price * $qty;
            $items[] = [
                'product_id'   => $it['product_id'] ?? null,
                'product_name' => $it['name'] ?? '',
                'spec'         => $it['spec'] ?? null,
                'qty'          => $qty,
                'unit'         => $it['unit'] ?? null,
                'unit_price'   => $price,
                'subtotal'     => $subtotal,
                'remark'       => $it['remark'] ?? null,
            ];
        }

        $orderDate = $delivery->issued_date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $order = Order::create([
            'order_no'           => $this->generateSaleOrderNo(),
            'customer_id'        => $delivery->customer_id,
            'source_document_id' => $this->docId,
            'type'               => Order::TYPE_SALE,
            'status'             => Order::STATUS_SHIPPED,
            'order_date'         => $orderDate,
            'delivery_date'      => $delivery->issued_date?->format('Y-m-d') ?? null,
            'total_amount'       => number_format(collect($items)->sum('subtotal'), 2, '.', ''),
            'currency'           => '¥',
            'remark'             => '由送货单 ' . $delivery->doc_no . ' 生成',
        ]);
        $order->items()->createMany($items);

        // 送货单关联这张新订单（"关联的订单状态显示为已发货"）
        $delivery->update(['order_id' => $order->id]);

        session()->flash('notify', '已根据送货单生成销售订单（已发货）：' . $order->order_no);

        return redirect()->route('orders.edit', $order->id);
    }

    /**
     * 对账单：依据已选客户 + 对账周期，把该客户在对账周期内的（已出货/已对账）销售订单
     * 明细逐行拉入对账明细。以出货日期优先、其次订单日期判定是否落在周期内。
     */
    public function generateStatementItems(): void
    {
        if ($this->type !== 'statement') {
            return;
        }
        if (! $this->selectedCustomerId) {
            session()->flash('notify', '请先选择客户，再生成对账明细');

            return;
        }

        $start = $this->data['period_start'] ?? null;
        $end = $this->data['period_end'] ?? null;

        $orders = Order::with('items')
            ->where('type', Order::TYPE_SALE)
            ->where('customer_id', $this->selectedCustomerId)
            ->where('status', Order::STATUS_SHIPPED)
            ->get();

        // 增量追加：保留本对账单已有的明细（含已对账/已结款的订单，避免整表替换导致已对账订单丢失），
        // 仅把周期内「新增」的已出货订单补进来。
        $existingNos = collect($this->data['items'] ?? [])
            ->pluck('order_no')
            ->filter()
            ->unique();

        $items = $this->data['items'] ?? [];
        $added = 0;
        foreach ($orders as $o) {
            if ($existingNos->contains($o->order_no)) {
                continue;
            }
            $ship = $o->delivery_date?->format('Y-m-d');
            $orderDate = $o->order_date?->format('Y-m-d');

            $inRange = false;
            if ($ship && $start && $end && $ship >= $start && $ship <= $end) {
                $inRange = true;
            } elseif (! $ship && $orderDate && $start && $end && $orderDate >= $start && $orderDate <= $end) {
                $inRange = true;
            }
            if (! $inRange) {
                continue;
            }

            $due = $orderDate ? date('Y-m-d', strtotime($orderDate . ' +30 days')) : '';
            foreach ($o->items as $it) {
                $items[] = [
                    'order_date' => $orderDate ?? '',
                    'name'       => $it->product_name,
                    'order_no'   => $o->order_no,
                    'ship_date'  => $ship ?? '',
                    'qty'        => $it->qty,
                    'unit'       => $it->unit,
                    'price'      => $it->unit_price,
                    'amount'     => $it->subtotal,
                    'due_date'   => $due,
                    'remark'     => '',
                ];
            }
            $added++;
        }

        if (empty($items)) {
            session()->flash('notify', '该客户在对账周期内没有已出货的订单');

            return;
        }

        $this->data['items'] = $items;
        $this->computeTotals();
        session()->flash('notify', $added > 0
            ? '已追加本期对账明细 ' . $added . ' 笔订单'
            : '本期没有可追加的新订单（现有明细已保留）');
    }

    /**
     * 生成销售订单号（XS-年-序号），与 OrderForm::generateOrderNo 同款规则。
     */
    protected function generateSaleOrderNo(): string
    {
        $prefix = 'XS';
        $year = now()->year;
        $maxSeq = Order::where('type', Order::TYPE_SALE)
            ->whereYear('created_at', $year)
            ->whereNotNull('order_no')
            ->get(['order_no'])
            ->map(fn ($o) => (int) substr((string) strrchr($o->order_no, '-') ?: '0', 1))
            ->max() ?? 0;

        return sprintf('%s-%d-%04d', $prefix, $year, $maxSeq + 1);
    }

    public function render(): View
    {
        $meta = config("document_types.types.{$this->type}", []);
        $sealKind = $this->sealKind();
        $sealOptions = $sealKind !== null
            ? app(BrandAssetService::class)->options($sealKind)
            : [];

        $doc = $this->docId ? Document::find($this->docId) : null;

        // v5.10.0：流程步骤条（仅已保存单据；采购等非销售流程返回空数组）
        $flowSteps = $doc ? FlowSteps::forDocument($doc) : [];

        // v5.10.0：页头返回来源（送货单→订单；合同→报价单；其余→单据列表）
        $backLinks = [
            'primary'   => ['label' => '← 单据列表', 'url' => route('documents.index')],
            'secondary' => null,
        ];
        if ($doc && $doc->type === 'delivery' && $doc->order_id) {
            $backOrder = Order::find($doc->order_id);
            if ($backOrder) {
                $backLinks['primary'] = ['label' => '← 返回订单 ' . $backOrder->order_no, 'url' => route('orders.edit', $backOrder->id)];
                $backLinks['secondary'] = ['label' => '单据列表', 'url' => route('documents.index')];
            }
        } elseif ($doc && $doc->type === 'contract' && $doc->quotation_id) {
            $backQuote = Document::find($doc->quotation_id);
            if ($backQuote) {
                $backLinks['primary'] = ['label' => '← 返回报价单 ' . $backQuote->doc_no, 'url' => route('documents.edit', $backQuote->id)];
                $backLinks['secondary'] = ['label' => '单据列表', 'url' => route('documents.index')];
            }
        }

        // v5.10.0：报价单页已生成的销售合同（存在时显示入口，不再显示生成按钮）
        $linkedContract = $doc && $doc->type === 'quotation'
            ? Document::where('type', 'contract')->where('quotation_id', $doc->id)->orderByDesc('id')->first()
            : null;

        return view('livewire.documents.form', [
            'meta'            => $meta,
            'sealEnabled'     => $sealKind !== null,
            'sealOptions'     => $sealOptions,
            'flowSteps'       => $flowSteps,
            'backLinks'       => $backLinks,
            'linkedContract'  => $linkedContract,
            'customerOptions' => Customer::orderBy('name')->get(['id', 'name', 'code']),
            // 关联订单下拉：默认仅显示该客户（若已选）的「草稿」销售订单，便于送货单关联待发货订单；
            // 若已关联某个订单（编辑场景），即使已发货也一并列出，避免下拉空白。
            'saleOrders'      => Order::where('type', Order::TYPE_SALE)
                ->where(function ($q) {
                    $q->where('status', Order::STATUS_DRAFT);
                    if ($this->selectedCustomerId) {
                        $q->where('customer_id', $this->selectedCustomerId);
                    }
                })
                ->when($this->selectedOrderId, fn ($q) => $q->orWhere('id', $this->selectedOrderId))
                ->orderByDesc('id')
                ->get(['id', 'order_no', 'customer_id']),
            // v5.9.0：本送货单已关联的订单（视图据此显示「已关联订单」入口，不再提供重复生成订单的按钮）。
            'linkedOrder'     => $this->selectedOrderId ? Order::find($this->selectedOrderId) : null,
            // 关联报价单下拉（合同页）：该客户（若已选）的报价单；编辑时也已关联的报价单一并列出
            'quotationOptions' => Document::where('type', 'quotation')
                ->when($this->selectedCustomerId, fn ($q) => $q->where('customer_id', $this->selectedCustomerId))
                ->when($this->selectedQuotationId, fn ($q) => $q->orWhere('id', $this->selectedQuotationId))
                ->orderByDesc('id')
                ->get(['id', 'doc_no', 'customer_id']),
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
