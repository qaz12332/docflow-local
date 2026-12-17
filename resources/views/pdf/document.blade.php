<?php
$data = $doc->data ?? [];
$company = $company ?? null;
$brand = '#2b4a6f';
$brand2 = '#6f8bad';
$soft = '#eaf0f6';
$fmt = fn($v) => '¥' . number_format((float) ($v ?? 0), 2, '.', ',');
$cur = $data['currency'] ?? '¥';
$payLabel = function ($p) use ($data) {
    if ($p === 'custom') return $data['payment_custom'] ?? '';
    return match ($p ?? '') {
        'prepay_50' => '预付 50%',
        'prepay_100' => '预付 100%（全款到账后发货）',
        'monthly_30' => '月结 30 天',
        default => ($p ?? ''),
    };
};
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>{{ $doc->typeLabel() }} {{ $doc->doc_no }}</title>
    <style>
        @page { size: A4; margin: 12mm 12mm 14mm 12mm; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; font-family: ArialUnicode, sans-serif; color: #1f2937; font-size: 11px; line-height: 1.55; }
        .wrap { max-width: 210mm; margin: 0 auto; }
        table { border-collapse: collapse; }
        .brand-bg { background: <?= $brand ?>; color: #fff; }
        table.doc-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        table.doc-table th { background: <?= $brand ?>; color: #fff; padding: 5px 6px; text-align: left; }
        table.doc-table td { border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: top; }
        table.doc-table tfoot td { font-weight: 700; background: <?= $soft ?>; }
        .title { text-align: center; font-size: 20px; font-weight: 800; letter-spacing: 4px; margin: 4px 0 2px; }
        .subtitle { text-align: center; font-size: 10px; color: #9ca3af; letter-spacing: 2px; margin-bottom: 4px; }
        .rule { height: 2.5px; background: <?= $brand ?>; border: 0; margin: 4px 0 10px; }
        .sec { font-weight: 700; color: <?= $brand ?>; border-left: 3px solid <?= $brand ?>; padding-left: 6px; margin: 12px 0 5px; font-size: 12px; }
        .remark { font-size: 10.5px; color: #4b5563; white-space: pre-wrap; }
        .meta-tbl td { width: 50%; vertical-align: top; padding: 0 10px 8px 0; font-size: 11px; }
        .box-tbl td { width: 50%; vertical-align: top; border: 1px solid #d1d5db; padding: 8px; font-size: 10.5px; }
        .box-tbl .h { font-weight: 700; color: #374151; margin-bottom: 3px; }
        .sign-tbl td { width: 50%; vertical-align: bottom; padding: 8px; font-size: 10.5px; }
        .sign-label { margin-bottom: 22px; min-height: 16px; }
        .sign-line { border-top: 1px solid #374151; padding-top: 3px; font-size: 10px; color: #6b7280; }
        .stamp { height: 78px; display: block; margin: 0 auto; }
        .issuer { text-align: center; color: #9ca3af; font-size: 10px; letter-spacing: 1px; margin-top: 18px; }
        .lh { line-height: 1.7; }
        .center { text-align: center; }
        .right { text-align: right; }
        .capital { font-weight: 800; }
        .head-tbl td { vertical-align: middle; }
        .co-name { font-size: 16px; font-weight: 800; color: #111827; }
        .co-en { font-size: 10px; color: #6b7280; }
        .co-contact { font-size: 9.5px; color: #4b5563; }
        .logo { height: 38px; }
    </style>
</head>
<body>
<div class="wrap">

    {{-- 页眉 --}}
    <table class="head-tbl"><tr>
        <td style="width:46px">
            @if($logoPath)<img src="{{ $logoPath }}" class="logo" alt="LOGO">@endif
        </td>
        <td>
            <div class="co-name">{{ $company->company_name ?? '' }}</div>
            <div class="co-en">{{ $company->brand_name ?? '' }}</div>
            <div class="co-contact">地址：{{ $company->address ?? '' }}　电话：{{ $company->phone ?? '' }}　税号：{{ $company->tax_number ?? '' }}</div>
        </td>
    </tr></table>
    <hr class="rule">

@switch($doc->type)

    {{-- 报价单 --}}
    @case('quotation')
        @php
            $cust = $doc->customer;
            $custName = $data['customer_name'] ?? ($cust?->name ?? '');
            $custAddr = $data['customer_address'] ?? ($cust?->address ?? '');
            $custContact = $data['contact'] ?? ($cust?->contact_name ?? '');
            $custPhone = $data['phone'] ?? ($cust?->phone ?? '');
        @endphp
        <div class="title">报 价 单</div>
        <div class="subtitle">QUOTATION</div>
        <hr class="rule">
        <table class="meta-tbl"><tr><td>
            <div class="lh">客户：{{ $custName }}<br>
            地址：{{ $custAddr }}<br>
            联系人 / 电话：{{ $custContact }} {{ $custPhone }}</div>
        </td><td>
            <div class="lh">报价单号：{{ $doc->doc_no }}<br>
            日期：{{ $doc->issued_date?->format('Y-m-d') ?? '' }}<br>
            有效期至：{{ $doc->valid_until?->format('Y-m-d') ?? '——' }}</div>
        </td></tr></table>
        <table class="doc-table">
            <thead><tr><th style="width:34px">序号</th><th>产品名称</th><th>规格</th><th style="width:54px">数量</th><th style="width:46px">单位</th><th style="width:78px">单价</th><th style="width:88px">金额</th></tr></thead>
            <tbody>
            @forelse(($data['items'] ?? []) as $i => $it)
                <tr><td>{{ $i+1 }}</td><td>{{ $it['name'] ?? '' }}</td><td>{{ $it['spec'] ?? '' }}</td><td>{{ $it['qty'] ?? '' }}</td><td>{{ $it['unit'] ?? '' }}</td><td>{{ $it['price'] ?? '' }}</td><td>{{ $it['amount'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="7" class="center" style="color:#9ca3af">（无明细）</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><td colspan="6" class="right">合计金额（{{ $cur }}）</td><td>{{ $data['total'] ?? '' }}</td></tr></tfoot>
        </table>
        <div class="sec">付款方式</div>
        <div class="remark">{{ $payLabel($data['payment'] ?? '') }}</div>
        @if(!empty($data['remark']))<div class="sec">备注</div><div class="remark">{{ $data['remark'] }}</div>@endif
        <table class="sign-tbl" style="margin-top:18px"><tr>
            <td><div class="sign-label">客户确认（签字 / 盖章）：</div><div class="sign-line">签收人：　　　　　日期：</div></td>
            <td>
                @if($stampAbs)<img src="{{ $stampAbs }}" class="stamp" alt="业务专用章">@endif
                <div class="sign-label">供方：{{ $company->company_name ?? '' }}</div><div class="sign-line">代表签字：　　　　日期：</div>
            </td>
        </tr></table>
        <div class="issuer">— 本报价单由 {{ $company->company_name ?? '' }} 出具 —</div>
        @break

    {{-- 送货单 --}}
    @case('delivery')
        @php
            $cust = $doc->customer;
            $custName = $data['customer_name'] ?? ($cust?->name ?? '');
            $custAddr = $data['customer_address'] ?? ($cust?->address ?? '');
            $custReceiver = $data['receiver'] ?? ($cust?->contact_name ?? '');
            $custPhone = $data['phone'] ?? ($cust?->phone ?? '');
        @endphp
        <div class="title">送 货 单</div>
        <div class="subtitle">DELIVERY NOTE</div>
        <hr class="rule">
        <table class="meta-tbl"><tr><td>
            <div class="lh">客户：{{ $custName }}<br>
            收货地址：{{ $custAddr }}<br>
            收货人 / 电话：{{ $custReceiver }}　{{ $custPhone }}</div>
        </td><td>
            <div class="lh">送货单号：{{ $doc->doc_no }}<br>
            日期：{{ $doc->issued_date?->format('Y-m-d') ?? '' }}<br>
            承运 / 物流：{{ $data['logistics'] ?? '——' }}</div>
        </td></tr></table>
        <table class="doc-table">
            <thead><tr><th style="width:34px">序号</th><th>产品名称</th><th>规格</th><th style="width:54px">数量</th><th style="width:46px">单位</th><th>备注</th></tr></thead>
            <tbody>
            @forelse(($data['items'] ?? []) as $i => $it)
                <tr><td>{{ $i+1 }}</td><td>{{ $it['name'] ?? '' }}</td><td>{{ $it['spec'] ?? '' }}</td><td>{{ $it['qty'] ?? '' }}</td><td>{{ $it['unit'] ?? '' }}</td><td>{{ $it['remark'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="6" class="center" style="color:#9ca3af">（无明细）</td></tr>
            @endforelse
            </tbody>
        </table>
        @if(!empty($data['shipper']))<div class="sec">发货信息</div><div class="remark">发货人：{{ $data['shipper'] ?? '' }}</div>@endif
        <table class="sign-tbl" style="margin-top:18px"><tr>
            <td><div class="sign-label">收货单位（签字 / 盖章）：</div><div class="sign-line">签收人：　　　　　日期：</div></td>
            <td>
                @if($stampAbs)<img src="{{ $stampAbs }}" class="stamp" alt="仓库专用章">@endif
                <div class="sign-label">发货单位：{{ $company->company_name ?? '' }}</div><div class="sign-line">送货人：　　　　　日期：</div>
            </td>
        </tr></table>
        <div class="issuer">— 本送货单由 {{ $company->company_name ?? '' }} 出具 —</div>
        @break

    {{-- 销售合同 --}}
    @case('contract')
        @php
            $cust = $doc->customer;
            $custName = $data['party_a_name'] ?? ($cust?->name ?? '');
            $custAddr = $data['party_a_address'] ?? ($cust?->address ?? '');
            $custRep = $data['party_a_rep'] ?? ($cust?->contact_name ?? '');
        @endphp
        <div class="title">销 售 合 同</div>
        <div class="subtitle">SALES CONTRACT</div>
        <hr class="rule">
        <table class="meta-tbl"><tr><td>
            <div class="lh">甲方（客户）：{{ $custName }}<br>
            地址：{{ $custAddr }}<br>
            法定代表人 / 代表：{{ $custRep }}</div>
        </td><td>
            <div class="lh">合同编号：{{ $doc->doc_no }}<br>
            签订日期：{{ $doc->issued_date?->format('Y-m-d') ?? '' }}<br>
            乙方：{{ $company->company_name ?? '' }}</div>
        </td></tr></table>
        <div class="sec">一、标的及金额</div>
        <table class="doc-table">
            <thead><tr><th style="width:34px">序号</th><th>产品名称</th><th>规格</th><th style="width:58px">数量</th><th style="width:88px">单价</th><th style="width:98px">金额</th></tr></thead>
            <tbody>
            @forelse(($data['items'] ?? []) as $i => $it)
                <tr><td>{{ $i+1 }}</td><td>{{ $it['name'] ?? '' }}</td><td>{{ $it['spec'] ?? '' }}</td><td>{{ $it['qty'] ?? '' }}</td><td>{{ $it['price'] ?? '' }}</td><td>{{ $it['amount'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="6" class="center" style="color:#9ca3af">（无明细）</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><td colspan="5" class="right">合同总金额（{{ $cur }}）</td><td>{{ $data['total'] ?? '' }}</td></tr></tfoot>
        </table>
        <div class="sec">二、交货期</div><div class="remark">{{ $data['delivery_term'] ?? '' }}</div>
        <div class="sec">三、付款方式</div><div class="remark">{{ $payLabel($data['payment'] ?? '') }}</div>
        @php $clauses = $data['legal_clauses'] ?? ''; @endphp
        @if(!empty(trim($clauses)))
            <div class="remark">{!! nl2br(e($clauses)) !!}</div>
        @else
            <div class="sec">四、质量保证</div><div class="remark">{{ $data['quality'] ?? '' }}</div>
            <div class="sec">五、违约责任</div><div class="remark">{{ $data['breach'] ?? '' }}</div>
            <div class="sec">六、争议解决</div><div class="remark">{{ $data['dispute'] ?? '' }}</div>
            @if(!empty($data['other_terms']))<div class="sec">七、其他约定</div><div class="remark">{{ $data['other_terms'] ?? '' }}</div>@endif
        @endif
        <table class="sign-tbl" style="margin-top:18px"><tr>
            <td><div class="sign-label">甲方（盖章）：{{ $data['party_a_name'] ?? '' }}</div><div class="sign-line">代表签字：　　　　日期：</div></td>
            <td>
                @if($stampAbs)<img src="{{ $stampAbs }}" class="stamp" alt="业务专用章">@endif
                <div class="sign-label">乙方（盖章）：{{ $company->company_name ?? '' }}</div><div class="sign-line">代表签字：　　　　日期：</div>
            </td>
        </tr></table>
        <div class="issuer">— 本合同由 {{ $company->company_name ?? '' }} 制定 —</div>
        @break

    {{-- 对账单 --}}
    @case('statement')
        <div class="title">对 账 明 细 表</div>
        <div class="subtitle">RECONCILIATION STATEMENT</div>
        <hr class="rule">
        <table class="meta-tbl"><tr>
            <td>对账单号：<strong>{{ $doc->doc_no }}</strong><br>对账周期：{{ $data['period_start'] ?? '' }} 至 {{ $data['period_end'] ?? '' }}<br>日期：{{ $data['doc_date'] ?? ($doc->issued_date?->format('Y-m-d') ?? '') }}</td>
            <td class="right">　</td>
        </tr></table>
        <table class="box-tbl" style="margin-bottom:8px"><tr>
            <td><div class="h">供货单位（我公司）</div>
                <div class="lh">单位名称：{{ $company->company_name ?? '' }}<br>单位地址：{{ $company->address ?? '' }}<br>联系人及电话：{{ $company->phone ?? '' }}<br>收款账号：{{ $company->bank_name ?? '' }} {{ $company->bank_account ?? '' }}</div></td>
            @php
                $cust = $doc->customer;
                $custName = $data['customer_name'] ?? ($cust?->name ?? '');
                $custAddr = $data['customer_address'] ?? ($cust?->address ?? '');
                $custContact = $data['customer_contact'] ?? ($cust?->contact_name ?? '');
                $custPhone = $data['customer_phone'] ?? ($cust?->phone ?? '');
            @endphp
            <td><div class="h">购货单位（客户）</div>
                <div class="lh">客户名称：{{ $custName }}<br>客户地址：{{ $custAddr }}<br>联系人及电话：{{ $custContact }} {{ $custPhone }}<br>收款账号：—</div></td>
        </tr></table>
        <table class="doc-table">
            <thead><tr><th style="width:62px">订单日期</th><th>品名</th><th style="width:94px">订单号</th><th style="width:62px">出货日期</th><th style="width:44px">数量</th><th style="width:38px">单位</th><th style="width:76px">单价(含税)</th><th style="width:90px">总金额</th><th style="width:62px">到期日</th><th>备注</th></tr></thead>
            <tbody>
            @forelse(($data['items'] ?? []) as $it)
                <tr><td>{{ $it['order_date'] ?? '' }}</td><td>{{ $it['name'] ?? '' }}</td><td>{{ $it['order_no'] ?? '' }}</td><td>{{ $it['ship_date'] ?? '' }}</td><td>{{ $it['qty'] ?? '' }}</td><td>{{ $it['unit'] ?? '' }}</td><td>{{ $fmt($it['price'] ?? 0) }}</td><td>{{ $fmt($it['amount'] ?? 0) }}</td><td>{{ $it['due_date'] ?? '' }}</td><td>{{ $it['remark'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="10" class="center" style="color:#9ca3af">（无明细）</td></tr>
            @endforelse
            </tbody>
        </table>
        <table class="doc-table" style="margin-top:10px;width:auto;margin-left:auto">
            <tbody>
                <tr><td style="border:0;background:#fff" class="right">期初累计应付金额</td><td style="width:140px">{{ $fmt($data['opening'] ?? 0) }}</td></tr>
                <tr><td style="border:0;background:#fff" class="right">本月发生金额</td><td>{{ $fmt($data['period_amount'] ?? 0) }}</td></tr>
                <tr><td style="border:0;background:#fff" class="right">本月付款金额</td><td>{{ $fmt($data['payment_made'] ?? 0) }}</td></tr>
                <tr><td style="border:0;background:#fff" class="right"><strong>累计应付货款金额</strong></td><td><strong>{{ $fmt($data['total_payable'] ?? 0) }}</strong></td></tr>
            </tbody>
        </table>
        <div class="remark" style="margin-top:12px">人民币大写金额：<span class="capital">{{ $data['capital_cn'] ?? '' }}</span>　小写：<span class="capital">{{ $fmt($data['total_payable'] ?? 0) }}</span></div>
        @if(!empty($data['remark']))<div class="sec">备注</div><div class="remark">{{ $data['remark'] }}</div>@endif
        <table class="sign-tbl" style="margin-top:18px"><tr>
            <td><div class="sign-label">供应商确认（盖章）：</div><div class="sign-line">日期：{{ $data['doc_date'] ?? '' }}</div></td>
            <td>
                @if($stampAbs)<img src="{{ $stampAbs }}" class="stamp" alt="财务专用章">@endif
                <div class="sign-label">购货单位确认（盖章）：</div><div class="sign-line">日期：</div>
            </td>
        </tr></table>
        <div class="issuer">— 本账单由 {{ $company->company_name ?? '' }} 出具 —</div>
        @break

    {{-- 采购订单 --}}
    @case('purchase')
        <div class="title">采 购 订 单</div>
        <div class="subtitle">PURCHASE ORDER</div>
        <hr class="rule">
        <table class="meta-tbl"><tr>
            <td>订单编号：<strong>{{ $doc->doc_no }}</strong><br>下单日期：{{ $data['doc_date'] ?? ($doc->issued_date?->format('Y-m-d') ?? '') }}<br>交货日期：{{ $data['delivery_date'] ?? '—' }}</td>
            <td class="right">　</td>
        </tr></table>
        <table class="box-tbl" style="margin-bottom:8px"><tr>
            <td><div class="h">采购方（我公司）</div>
                <div class="lh">单位名称：{{ $company->company_name ?? '' }}<br>单位地址：{{ $company->address ?? '' }}<br>联系人及电话：{{ $company->phone ?? '' }}</div></td>
            <td><div class="h">供应商</div>
                <div class="lh">供应商名称：{{ $data['supplier_name'] ?? '' }}<br>供应商地址：{{ $data['supplier_address'] ?? '' }}<br>联系人及电话：{{ $data['supplier_contact'] ?? '' }} {{ $data['supplier_phone'] ?? '' }}</div></td>
        </tr></table>
        <div class="sec">采购明细</div>
        <table class="doc-table">
            <thead><tr><th style="width:38px">序号</th><th>品名</th><th>规格</th><th style="width:44px">数量</th><th style="width:38px">单位</th><th style="width:76px">单价</th><th style="width:90px">金额</th><th>备注</th></tr></thead>
            <tbody>
            @forelse(($data['items'] ?? []) as $i => $it)
                <tr><td>{{ $i+1 }}</td><td>{{ $it['name'] ?? '' }}</td><td>{{ $it['spec'] ?? '' }}</td><td>{{ $it['qty'] ?? '' }}</td><td>{{ $it['unit'] ?? '' }}</td><td>{{ $fmt($it['price'] ?? 0) }}</td><td>{{ $fmt($it['amount'] ?? 0) }}</td><td>{{ $it['remark'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="8" class="center" style="color:#9ca3af">（无明细）</td></tr>
            @endforelse
            </tbody>
        </table>
        <table class="doc-table" style="margin-top:10px;width:auto;margin-left:auto">
            <tbody><tr><td style="border:0;background:#fff" class="right"><strong>合计金额</strong></td><td style="width:140px"><strong>{{ $fmt($data['total'] ?? 0) }}</strong></td></tr></tbody>
        </table>
        <div class="sec">付款条件</div><div class="remark">{{ $data['payment_terms'] ?? '' }}</div>
        @if(!empty($data['remark']))<div class="sec">备注</div><div class="remark">{{ $data['remark'] }}</div>@endif
        <table class="sign-tbl" style="margin-top:18px"><tr>
            <td>
                @if($stampAbs)<img src="{{ $stampAbs }}" class="stamp" alt="业务专用章">@endif
                <div class="sign-label">采购方（盖章）：</div><div class="sign-line">日期：{{ $data['doc_date'] ?? '' }}</div></td>
            <td><div class="sign-label">供应商确认（盖章）：</div><div class="sign-line">日期：</div></td>
        </tr></table>
        <div class="issuer">— 本采购订单由 {{ $company->company_name ?? '' }} 出具 —</div>
        @break

    {{-- 产品说明书 --}}
    @case('manual')
        <div class="title">产 品 数 据 表</div>
        <div class="subtitle">PRODUCT DATA SHEET</div>
        <hr class="rule">
        <div class="center" style="margin:6px 0 4px">
            <div style="font-size:17px;font-weight:800;color:#111827">{{ $data['prod_cn'] ?? '' }}</div>
            <div style="font-size:11px;color:#6b7280;letter-spacing:1px">{{ $data['prod_en'] ?? '' }}</div>
        </div>
        <table class="meta-tbl" style="margin:6px 0"><tr>
            <td>文件编号：{{ $doc->doc_no ?: ($data['file_no'] ?? '') }}</td>
            <td>版本：{{ $data['version'] ?? '' }}</td>
            <td>生效日期：{{ $data['effective_date'] ?? '' }}</td>
            <td>制定单位：{{ $company->company_name ?? '' }}</td>
        </tr></table>
        <div class="sec">一、简介</div><div class="remark">{{ $data['intro'] ?? '' }}</div>
        <div class="sec">二、镀层特点</div><div class="remark">{{ $data['features'] ?? '' }}</div>
        <div class="sec">三、药液组成及操作条件</div>
        <table class="doc-table"><thead><tr><th>操作项目</th><th>范围</th><th>标准</th></tr></thead><tbody>
            @forelse(($data['conditions'] ?? []) as $r)<tr><td>{{ $r['project'] ?? '' }}</td><td>{{ $r['range'] ?? '' }}</td><td>{{ $r['standard'] ?? '' }}</td></tr>
            @empty<tr><td colspan="3" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec" style="margin-top:14px">3.1 开缸物料明细</div>
        <table class="doc-table"><thead><tr><th>物料名称</th><th>开缸用量</th><th>存放稳定期</th></tr></thead><tbody>
            @forelse(($data['startup_materials'] ?? []) as $r)<tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['amount'] ?? '' }}</td><td>{{ $r['shelf'] ?? '' }}</td></tr>
            @empty<tr><td colspan="3" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec" style="margin-top:14px">3.2 配槽及补充物料明细</div>
        <table class="doc-table"><thead><tr><th>物料名称</th><th>补充量</th><th>存放稳定期</th></tr></thead><tbody>
            @forelse(($data['replenish_materials'] ?? []) as $r)<tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['amount'] ?? '' }}</td><td>{{ $r['shelf'] ?? '' }}</td></tr>
            @empty<tr><td colspan="3" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec">四、设备</div><div class="remark">{{ $data['equipment'] ?? '' }}</div>
        <div class="sec">五、建浴步骤</div><div class="remark">{{ $data['bath_steps'] ?? '' }}</div>
        <div class="sec">六、药液补充及维护</div><div class="remark">{{ $data['maintenance'] ?? '' }}</div>
        <div class="sec">七、包装</div>
        <table class="doc-table"><thead><tr><th>物料名称</th><th>包装规格</th></tr></thead><tbody>
            @forelse(($data['packaging'] ?? []) as $r)<tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['spec'] ?? '' }}</td></tr>
            @empty<tr><td colspan="2" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec">八、存储和处理</div><div class="remark">{{ $data['storage'] ?? '' }}</div>
        <div class="sec">九、异常处理</div><div class="remark">{{ $data['troubleshooting'] ?? '' }}</div>
        <div class="sec">十、技术支持</div><div class="remark">{{ $data['tech_support'] ?? '' }}</div>
        <div class="issuer">— 由 {{ $company->company_name ?? '' }} 制定，未经授权不得复制或传播 —</div>
        @break

    {{-- 产品 SDS --}}
    @case('msds')
        <div class="title">安 全 资 料 表</div>
        <div class="subtitle">SAFETY DATA SHEET</div>
        <hr class="rule">
        <div class="center" style="margin:6px 0 4px">
            <div style="font-size:17px;font-weight:800;color:#111827">{{ $data['prod_cn'] ?? '' }}</div>
            <div style="font-size:11px;color:#6b7280;letter-spacing:1px">{{ $data['prod_en'] ?? '' }}</div>
        </div>
        <table class="meta-tbl" style="margin:6px 0"><tr>
            <td>文件编号：{{ $doc->doc_no ?: ($data['file_no'] ?? '') }}</td>
            <td>版本：{{ $data['version'] ?? '' }}</td>
            <td>生效日期：{{ $data['effective_date'] ?? '' }}</td>
            <td>制定单位：{{ $company->company_name ?? '' }}</td>
        </tr></table>
        <div class="sec">一、物品与厂商资料</div>
        <table class="doc-table"><thead><tr><th style="width:30%">项目</th><th>内容</th></tr></thead><tbody>
            @forelse(($data['msds_items'] ?? []) as $r)<tr><td>{{ $r['item'] ?? '' }}</td><td>{{ $r['content'] ?? '' }}</td></tr>
            @empty<tr><td colspan="2" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec">二、危害辨识数据</div>
        <div class="remark">{{ $data['hazard_class'] ?? '' }}</div>
        <table class="doc-table" style="margin-top:8px"><thead><tr><th style="width:30%">项目</th><th>内容</th></tr></thead><tbody>
            <tr><td>警示语</td><td>{{ $data['signal_word'] ?? '' }}</td></tr>
            <tr><td>象征符号</td><td>{{ $data['symbol'] ?? '' }}</td></tr>
        </tbody></table>
        <div class="remark" style="margin-top:8px">{{ $data['hazard_msgs'] ?? '' }}</div>
        @if(!empty($data['precautions']))<div class="remark" style="margin-top:6px"><strong>危害防范措施：</strong>{{ $data['precautions'] }}</div>@endif
        <div class="sec">三、成分辨识资料</div>
        <table class="doc-table"><thead><tr><th>成分名称</th><th>同义名称</th><th>浓度范围（%）</th><th>CAS No.</th></tr></thead><tbody>
            @forelse(($data['components'] ?? []) as $r)<tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['syn'] ?? '' }}</td><td>{{ $r['conc'] ?? '' }}</td><td>{{ $r['cas'] ?? '' }}</td></tr>
            @empty<tr><td colspan="4" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec">四、急救措施</div><div class="remark">{{ $data['first_aid'] ?? '' }}</div>
        <div class="sec">五、灭火措施</div><div class="remark">{{ $data['fire'] ?? '' }}</div>
        <div class="sec">六、泄漏处理方法</div><div class="remark">{{ $data['spill'] ?? '' }}</div>
        <div class="sec">七、安全处置与储存方法</div><div class="remark">{{ $data['handling'] ?? '' }}</div>
        <div class="sec">八、暴露预防措施</div><div class="remark">{{ $data['exposure'] ?? '' }}</div>
        <div class="sec">九、物理及化学性质</div>
        <table class="doc-table"><thead><tr><th style="width:40%">项目</th><th>数值</th></tr></thead><tbody>
            @forelse(($data['physchem'] ?? []) as $r)<tr><td>{{ $r['item'] ?? '' }}</td><td>{{ $r['value'] ?? '' }}</td></tr>
            @empty<tr><td colspan="2" class="center" style="color:#9ca3af">（无）</td></tr>@endforelse
        </tbody></table>
        <div class="sec">十、安定性及反应性</div><div class="remark">{{ $data['stability'] ?? '' }}</div>
        <div class="sec">十一、毒性资料</div><div class="remark">{{ $data['toxicity'] ?? '' }}</div>
        <div class="sec">十二、生态资料</div><div class="remark">{{ $data['eco'] ?? '' }}</div>
        <div class="sec">十三、废弃处置方法</div><div class="remark">{{ $data['disposal'] ?? '' }}</div>
        <div class="sec">十四、运送资料</div>
        <table class="doc-table"><tbody>
            <tr><td style="width:30%;border:1px solid #d1d5db">运输危害分类</td><td>{{ $data['transport_class'] ?? '' }}</td></tr>
            <tr><td style="border:1px solid #d1d5db">包装分类</td><td>{{ $data['transport_pkg'] ?? '' }}</td></tr>
            <tr><td style="border:1px solid #d1d5db">海洋污染物</td><td>{{ $data['transport_marine'] ?? '' }}</td></tr>
            <tr><td style="border:1px solid #d1d5db">特殊运送方法及注意事项</td><td>{{ $data['transport_note'] ?? '' }}</td></tr>
        </tbody></table>
        <div class="sec">十五、法规资料</div><div class="remark">{{ $data['regulatory'] ?? '' }}</div>
        <div class="sec">十六、其它数据</div><div class="remark">{{ $data['references'] ?? '' }}</div>
        <div class="remark" style="margin-top:6px">制表单位：{{ $company->company_name ?? '' }}　制表日期：{{ $data['effective_date'] ?? '' }}　版本：{{ $data['version'] ?? '' }}</div>
        <div class="issuer">— 由 {{ $company->company_name ?? '' }} 制定，未经授权不得复制或传播 —</div>
        @break

    @default
        <div class="title">{{ $doc->typeLabel() }}</div>
        <div class="remark" style="margin-top:20px">该类型暂不支持 PDF 导出。</div>
@endswitch

</div>
</body>
</html>
