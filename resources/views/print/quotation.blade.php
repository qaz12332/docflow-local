@php $data = $doc->data ?? []; @endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>报价单 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">报 价 单</div>
    <div class="doc-subtitle">QUOTATION</div>
    <hr class="doc-rule">

    @php
        $cust = $doc->customer;
        $custName = $data['customer_name'] ?? ($cust?->name ?? '');
        $custAddr = $data['customer_address'] ?? ($cust?->address ?? '');
        $custContact = $data['contact'] ?? ($cust?->contact_name ?? '');
        $custPhone = $data['phone'] ?? ($cust?->phone ?? '');
    @endphp
    <div class="doc-meta">
        <div>
            客户：{{ $custName }}<br>
            地址：{{ $custAddr }}<br>
            联系人 / 电话：{{ $custContact }} {{ $custPhone }}
        </div>
        <div class="right">
            报价单号：{{ $doc->doc_no }}<br>
            日期：{{ $doc->issued_date?->format('Y-m-d') ?? '' }}<br>
            有效期至：{{ $doc->valid_until?->format('Y-m-d') ?? '——' }}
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
                <th style="width:80px">单价</th>
                <th style="width:90px">金额</th>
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
                    <td>{{ $it['price'] ?? '' }}</td>
                    <td>{{ $it['amount'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#9ca3af">（无明细）</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" style="text-align:right">合计金额（{{ $data['currency'] ?? '¥' }}）</td>
                <td>{{ $data['total'] ?? '' }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="section" style="margin-top:14px">
        <div class="doc-sec-title"><span class="t">付款方式</span><span class="line"></span></div>
        <div class="remark">{{ ($data['payment'] ?? '') == 'custom' ? ($data['payment_custom'] ?? '') : match($data['payment'] ?? '') { 'prepay_50' => '预付 50%', 'prepay_100' => '预付 100%（全款到账后发货）', 'monthly_30' => '月结 30 天', default => ($data['payment'] ?? '') } }}</div>
    </div>

    @if(!empty($data['remark']))
    <div class="section">
        <div class="doc-sec-title"><span class="t">备注</span><span class="line"></span></div>
        <div class="remark">{{ $data['remark'] }}</div>
    </div>
    @endif

    <div class="sign-grid">
        <div class="sign-box">
            <div class="sign-label">客户确认（签字 / 盖章）：</div>
            <div class="sign-line">签收人：　　　　　日期：</div>
        </div>
        <div class="sign-box">
            @if($stampUrl)<img src="{{ $stampUrl }}" class="stamp" alt="业务专用章">@endif
            <div class="sign-label">供方：{{ $company->company_name ?? '' }}</div>
            <div class="sign-line">代表签字：　　　　日期：</div>
        </div>
    </div>

    <div class="doc-issuer">— 本报价单由 {{ $company->company_name ?? '' }} 出具 —</div>
</div>
</body>
</html>
