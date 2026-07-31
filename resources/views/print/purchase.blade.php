@php
    $data = $doc->data ?? [];
    $fmt = fn($v) => '¥' . number_format((float) ($v ?? 0), 2, '.', ',');
    $rows = $data['items'] ?? [];
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>采购订单 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">采 购 订 单</div>
    <div class="doc-subtitle">PURCHASE ORDER</div>
    <hr class="doc-rule">

    <div class="doc-meta">
        <div>订单编号：<strong>{{ $doc->doc_no }}</strong></div>
        <div class="right">
            下单日期：{{ $data['doc_date'] ?? $doc->issued_date ?? '' }}<br>
            交货日期：{{ $data['delivery_date'] ?? '—' }}
        </div>
    </div>

    <div class="dual-meta">
        <div class="col">
            <div class="h">采购方（我公司）</div>
            <div>单位名称：{{ $company->company_name ?? '' }}</div>
            <div>单位地址：{{ $company->address ?? '' }}</div>
            <div>联系人及电话：{{ $company->phone ?? '' }}</div>
        </div>
        <div class="col">
            <div class="h">供应商</div>
            <div>供应商名称：{{ $data['supplier_name'] ?? '' }}</div>
            <div>供应商地址：{{ $data['supplier_address'] ?? '' }}</div>
            <div>联系人及电话：{{ $data['supplier_contact'] ?? '' }} {{ $data['supplier_phone'] ?? '' }}</div>
        </div>
    </div>

    <div class="doc-sec-title"><span class="t">采购明细</span><span class="line"></span></div>
    <table class="doc-table">
        <thead>
            <tr>
                <th style="width:40px">序号</th>
                <th>品名</th>
                <th>规格</th>
                <th style="width:46px">数量</th>
                <th style="width:40px">单位</th>
                <th style="width:78px">单价</th>
                <th style="width:92px">金额</th>
                <th>备注</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $it)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $it['name'] ?? '' }}</td>
                    <td>{{ $it['spec'] ?? '' }}</td>
                    <td>{{ $it['qty'] ?? '' }}</td>
                    <td>{{ $it['unit'] ?? '' }}</td>
                    <td>{{ $fmt($it['price'] ?? 0) }}</td>
                    <td>{{ $fmt($it['amount'] ?? 0) }}</td>
                    <td>{{ $it['remark'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;color:#9ca3af">（无明细）</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="doc-table" style="margin-top:10px;width:auto;margin-left:auto">
        <tbody>
            <tr><td style="border:0;background:#fff;text-align:right;font-weight:700">合计金额</td><td style="width:140px;font-weight:700">{{ $fmt($data['total'] ?? 0) }}</td></tr>
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">付款条件</span><span class="line"></span></div>
    <div class="remark">{{ $data['payment_terms'] ?? '' }}</div>

    @if(!empty($data['remark']))
    <div class="section" style="margin-top:14px">
        <div class="doc-sec-title"><span class="t">备注</span><span class="line"></span></div>
        <div class="remark">{{ $data['remark'] }}</div>
    </div>
    @endif

    <div class="sign-grid">
        <div class="sign-box">
            @if($stampUrl)<img src="{{ $stampUrl }}" class="stamp" alt="业务专用章">@endif
            <div class="sign-label">采购方（盖章）：</div>
            <div class="sign-line">日期：{{ $data['doc_date'] ?? '' }}</div>
        </div>
        <div class="sign-box" style="text-align:right">
            <div class="sign-label" style="text-align:left">供应商确认（盖章）：</div>
            <div class="sign-line">日期：</div>
        </div>
    </div>

    <div class="doc-issuer">— 本采购订单由 {{ $company->company_name ?? '' }} 出具 —</div>
</div>
</body>
</html>
