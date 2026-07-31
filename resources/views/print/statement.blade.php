@php
    $data = $doc->data ?? [];
    $fmt = fn($v) => '¥' . number_format((float) ($v ?? 0), 2, '.', ',');
    $rows = $data['items'] ?? [];
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>对账单 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">对 账 明 细 表</div>
    <div class="doc-subtitle">RECONCILIATION STATEMENT</div>
    <hr class="doc-rule">

    <div class="doc-meta">
        <div>对账单号：<strong>{{ $doc->doc_no }}</strong></div>
        <div class="right">
            对账周期：{{ $data['period_start'] ?? '' }} 至 {{ $data['period_end'] ?? '' }}<br>
            日期：{{ $data['doc_date'] ?? ($doc->issued_date?->format('Y-m-d') ?? '') }}
        </div>
    </div>

    <div class="dual-meta">
        <div class="col">
            <div class="h">供货单位（我公司）</div>
            <div>单位名称：{{ $company->company_name ?? '' }}</div>
            <div>单位地址：{{ $company->address ?? '' }}</div>
            <div>联系人及电话：{{ $company->phone ?? '' }}</div>
            <div>收款账号：{{ $company->bank_name ?? '' }} {{ $company->bank_account ?? '' }}</div>
        </div>
        <div class="col">
            @php
                $cust = $doc->customer;
                $custName = $data['customer_name'] ?? ($cust?->name ?? '');
                $custAddr = $data['customer_address'] ?? ($cust?->address ?? '');
                $custContact = $data['customer_contact'] ?? ($cust?->contact_name ?? '');
                $custPhone = $data['customer_phone'] ?? ($cust?->phone ?? '');
            @endphp
            <div class="h">购货单位（客户）</div>
            <div>客户名称：{{ $custName }}</div>
            <div>客户地址：{{ $custAddr }}</div>
            <div>联系人及电话：{{ $custContact }} {{ $custPhone }}</div>
            <div>收款账号：—</div>
        </div>
    </div>

    <table class="doc-table">
        <thead>
            <tr>
                <th style="width:64px">订单日期</th>
                <th>品名</th>
                <th style="width:96px">订单号</th>
                <th style="width:64px">出货日期</th>
                <th style="width:46px">数量</th>
                <th style="width:40px">单位</th>
                <th style="width:78px">单价(含税)</th>
                <th style="width:92px">总金额</th>
                <th style="width:64px">到期日</th>
                <th>备注</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $it)
                <tr>
                    <td>{{ $it['order_date'] ?? '' }}</td>
                    <td>{{ $it['name'] ?? '' }}</td>
                    <td>{{ $it['order_no'] ?? '' }}</td>
                    <td>{{ $it['ship_date'] ?? '' }}</td>
                    <td>{{ $it['qty'] ?? '' }}</td>
                    <td>{{ $it['unit'] ?? '' }}</td>
                    <td>{{ $fmt($it['price'] ?? 0) }}</td>
                    <td>{{ $fmt($it['amount'] ?? 0) }}</td>
                    <td>{{ $it['due_date'] ?? '' }}</td>
                    <td>{{ $it['remark'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;color:#9ca3af">（无明细）</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="doc-table" style="margin-top:10px;width:auto;margin-left:auto">
        <tbody>
            <tr><td style="border:0;background:#fff;text-align:right">期初累计应付金额</td><td style="width:140px">{{ $fmt($data['opening'] ?? 0) }}</td></tr>
            <tr><td style="border:0;background:#fff;text-align:right">本月发生金额</td><td>{{ $fmt($data['period_amount'] ?? 0) }}</td></tr>
            <tr><td style="border:0;background:#fff;text-align:right">本月付款金额</td><td>{{ $fmt($data['payment_made'] ?? 0) }}</td></tr>
            <tr><td style="border:0;background:#fff;text-align:right;font-weight:700">累计应付货款金额</td><td style="font-weight:700">{{ $fmt($data['total_payable'] ?? 0) }}</td></tr>
        </tbody>
    </table>

    <div class="total-row" style="justify-content:flex-start;gap:40px;margin-top:14px">
        <div>人民币大写金额：<span class="capital num-cn">{{ $data['capital_cn'] ?? '' }}</span></div>
        <div>小写：<span class="capital">{{ $fmt($data['total_payable'] ?? 0) }}</span></div>
    </div>

    @if(!empty($data['remark']))
    <div class="section" style="margin-top:14px">
        <div class="doc-sec-title"><span class="t">备注</span><span class="line"></span></div>
        <div class="remark">{{ $data['remark'] }}</div>
    </div>
    @endif

    <div class="sign-grid">
        <div class="sign-box">
            <div class="sign-label">供应商确认（盖章）：</div>
            <div class="sign-line">日期：{{ $data['doc_date'] ?? '' }}</div>
        </div>
        <div class="sign-box">
            @if($stampUrl)<img src="{{ $stampUrl }}" class="stamp" alt="财务专用章">@endif
            <div class="sign-label">购货单位确认（盖章）：</div>
            <div class="sign-line">日期：</div>
        </div>
    </div>

    <div class="doc-issuer">— 本账单由 {{ $company->company_name ?? '' }} 出具 —</div>
</div>
</body>
</html>
