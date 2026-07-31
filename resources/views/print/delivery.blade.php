@php $data = $doc->data ?? []; @endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>送货单 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">送 货 单</div>
    <div class="doc-subtitle">DELIVERY NOTE</div>
    <hr class="doc-rule">

    @php
        $cust = $doc->customer;
        $custName = $data['customer_name'] ?? ($cust?->name ?? '');
        $custAddr = $data['customer_address'] ?? ($cust?->address ?? '');
        $custReceiver = $data['receiver'] ?? ($cust?->contact_name ?? '');
        $custPhone = $data['phone'] ?? ($cust?->phone ?? '');
    @endphp
    <div class="doc-meta">
        <div>
            客户：{{ $custName }}<br>
            收货地址：{{ $custAddr }}<br>
            收货人 / 电话：{{ $custReceiver }}　{{ $custPhone }}
        </div>
        <div class="right">
            送货单号：{{ $doc->doc_no }}<br>
            日期：{{ $doc->issued_date?->format('Y-m-d') ?? '' }}<br>
            承运 / 物流：{{ $data['logistics'] ?? '——' }}
        </div>
    </div>

    <table class="doc-table">
        <thead>
            <tr>
                <th style="width:36px">序号</th>
                <th>产品名称</th>
                <th>规格</th>
                <th style="width:56px">数量</th>
                <th style="width:48px">单位</th>
                <th>备注</th>
            </tr>
        </thead>
        <tbody>
            @forelse(($data['items'] ?? []) as $i => $it)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $it['name'] ?? '' }}</td>
                    <td>{{ $it['spec'] ?? '' }}</td>
                    <td>{{ $it['qty'] ?? '' }}</td>
                    <td>{{ $it['unit'] ?? '' }}</td>
                    <td>{{ $it['remark'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;color:#9ca3af">（无明细）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section" style="margin-top:14px">
        <div class="doc-sec-title"><span class="t">发货信息</span><span class="line"></span></div>
        <div class="remark">发货人：{{ $data['shipper'] ?? '' }}</div>
    </div>

    <div class="sign-grid">
        <div class="sign-box">
            <div class="sign-label">收货单位（签字 / 盖章）：</div>
            <div class="sign-line">签收人：　　　　　日期：</div>
        </div>
        <div class="sign-box">
            @if($stampUrl)<img src="{{ $stampUrl }}" class="stamp" alt="仓库专用章">@endif
            <div class="sign-label">发货单位：{{ $company->company_name ?? '' }}</div>
            <div class="sign-line">送货人：　　　　　日期：</div>
        </div>
    </div>

    <div class="doc-issuer">— 本送货单由 {{ $company->company_name ?? '' }} 出具 —</div>
</div>
</body>
</html>
