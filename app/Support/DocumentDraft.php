<?php

namespace App\Support;

use App\Livewire\DocumentForm;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Document;

/**
 * v5.11.0：新建单据「空白草稿」工厂。
 *
 * 用户点「新建 XX」时直接建一张空白草稿并跳到带流程条的编辑页（不再经过旧的空白新建页）。
 * 这里的「新建默认数据」「客户字段映射」「空白行结构」「单号规则」都与 DocumentForm 共用同一来源，
 * 避免两处漂移。
 */
class DocumentDraft
{
    /**
     * 各类型新建默认数据（与 DocumentForm::mount() 新建模式共用同一份）。
     *
     * @return array<string, mixed>
     */
    public static function defaultData(?string $type): array
    {
        $company = CompanySetting::current();
        $techSupport = self::techSupportLine($company);

        return match ($type) {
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
                'items'        => [self::blankItem('quotation', 'quotation')],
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
                'items'        => [self::blankItem('delivery', 'delivery')],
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
                'legal_clauses' => DocumentForm::DEFAULT_LEGAL_CLAUSES,
                'items'         => [self::blankItem('contract', 'contract')],
            ],
            'statement' => [
                'period_start' => now()->startOfMonth()->format('Y-m-d'),
                'period_end'   => now()->endOfMonth()->format('Y-m-d'),
                'doc_date'     => now()->format('Y-m-d'),
                'customer_name' => '', 'customer_address' => '', 'customer_contact' => '', 'customer_phone' => '',
                'opening' => '0.00', 'payment_made' => '0.00',
                'remark' => "1. 发票未税金额必须与账单未税金额一致，如有偏差可能导致退票。\n2. 如有异议请于收到对账单后5个工作日内提出，逾期视为确认。",
                'items' => [self::blankItem('statement', 'statement')],
            ],
            'manual' => [
                'file_no' => '', 'version' => 'A', 'effective_date' => now()->format('Y-m-d'),
                'prod_cn' => '', 'prod_en' => '',
                'intro' => "（产品简介：工艺适用方式、镀层特性与典型用途）",
                'features' => "（镀层特点：密度、硬度、pH 稳定性等关键指标）",
                'conditions' => [self::blankItem('manual', 'conditions')],
                'startup_materials' => [self::blankItem('manual', 'startup_materials')],
                'replenish_materials' => [self::blankItem('manual', 'replenish_materials')],
                'equipment' => "（设备要求：槽体、阳极、通风、加热、搅拌、过滤、整流等）",
                'bath_steps' => "（建浴步骤）",
                'maintenance' => "（药液补充及维护）",
                'packaging' => [self::blankItem('manual', 'packaging')],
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
                'components' => [self::blankItem('msds', 'components')],
                'first_aid' => "（急救措施：吸入 / 皮肤接触 / 眼睛接触 / 食入）",
                'fire' => "（灭火措施）",
                'spill' => "（泄漏处理方法）",
                'handling' => "（安全处置与储存方法）",
                'exposure' => "（暴露预防措施）",
                'physchem' => [self::blankItem('msds', 'physchem')],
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
                'remark' => self::defaultDisclaimer(),
                'items' => [self::blankItem('purchase', 'purchase')],
            ],
            default => ['items' => [['name' => '']]],
        };
    }

    /**
     * 依「表键」返回空白行（与 DocumentForm::blankItem 完全同源）。
     */
    public static function blankItem(?string $docType, string $key): array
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
            default => match ($docType) {
                'quotation' => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => ''],
                'delivery'  => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'remark' => ''],
                'contract'  => ['name' => '', 'spec' => '', 'qty' => '', 'price' => '', 'amount' => ''],
                'statement' => ['order_date' => '', 'name' => '', 'order_no' => '', 'ship_date' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => '', 'due_date' => '', 'remark' => ''],
                'purchase'  => ['name' => '', 'spec' => '', 'qty' => '', 'unit' => '', 'price' => '', 'amount' => '', 'remark' => ''],
                default     => ['name' => ''],
            },
        };
    }

    /**
     * 采购订单免责条款：兼容读取历史 DB 值，空值回退 config 出厂默认模板。
     */
    public static function defaultDisclaimer(): string
    {
        $setting = CompanySetting::current();
        $value = $setting?->disclaimer_purchase;

        return (string) ($value ?: config('disclaimer.purchase'));
    }

    /**
     * 技术支持语（白牌化：读客户公司名称；未设置时用中性文案，绝不写死任何具体品牌）。
     */
    public static function techSupportLine($company): string
    {
        $companyName = trim((string) ($company?->company_name ?? ''));

        return $companyName !== ''
            ? "请联系{$companyName}技术工程师，以获取专业技术支持。"
            : '请联系本公司技术工程师，以获取专业技术支持。';
    }

    /**
     * 选择客户后，按文档类型把客户主数据自动带出到对应字段（与 DocumentForm::updatedSelectedCustomerId 共用）。
     * 仅覆盖当前类型 data 中已存在的键，避免写入无关字段。
     */
    public static function applyCustomerFields(array &$data, ?string $type, Customer $c): void
    {
        $maps = [
            'quotation' => ['customer_name' => 'name', 'customer_address' => 'address', 'contact' => 'contact_name', 'phone' => 'phone'],
            'delivery'  => [
                'customer_name'    => 'name',
                'customer_address' => fn ($c) => $c->shipping_address ?: $c->address,
            ],
            'statement' => [
                'customer_name'     => 'name',
                'customer_address'  => fn ($c) => $c->shipping_address ?: $c->address,
                'customer_contact'  => 'contact_name',
                'customer_phone'    => 'phone',
            ],
            'contract'  => [
                'party_a_name'    => 'name',
                'party_a_address' => 'address',
                'party_a_rep'     => 'contact_name',
            ],
        ];

        $map = $maps[$type] ?? [];
        foreach ($map as $dataKey => $custKey) {
            if (array_key_exists($dataKey, $data)) {
                $val = is_callable($custKey) ? $custKey($c) : ($c->{$custKey} ?? '');
                $data[$dataKey] = $val;
            }
        }
    }

    /**
     * 按类型生成下一个单号（与 DocumentForm::generateDocNoForType 同一算法）。
     */
    public static function nextDocNo(string $type): string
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

    /**
     * 新建一张空白草稿（编号 / 标题 / 今天日期 / 客户 / 该类型默认数据），返回落库后的 Document。
     */
    public static function create(string $type, ?int $customerId = null): Document
    {
        $data = self::defaultData($type);

        $customer = $customerId ? Customer::find($customerId) : null;
        if ($customer) {
            self::applyCustomerFields($data, $type, $customer);

            // 客户页「＋ 新建采购订单」：以所点客户作为本次供应商抬头（与 DocumentForm mount 同口径）。
            if ($type === 'purchase') {
                $data['supplier_name'] = $customer->name ?? '';
                $data['supplier_contact'] = $customer->contact_name ?? '';
                $data['supplier_phone'] = $customer->phone ?? '';
                $data['supplier_address'] = $customer->address ?? '';
            }
        }

        $docNo = self::nextDocNo($type);
        $meta = config("document_types.types.{$type}", []);
        $label = $meta['label'] ?? $type;

        return Document::create([
            'type'         => $type,
            'doc_no'       => $docNo,
            'title'        => $label . ' ' . $docNo,
            'issued_date'  => now()->format('Y-m-d'),
            'customer_id'  => $customer?->id,
            'quotation_id' => null,
            'order_id'     => null,
            'data'         => $data,
        ]);
    }
}
