@php
    $fmt = fn($v) => '¥' . number_format((float) ($v ?? 0), 2, '.', ',');
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>财务报表 {{ $from }} ~ {{ $to }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $docNo])
    <div class="doc-header">
        <div class="doc-logo">
            @if($company && $company->logo_path)
                <img src="{{ asset('storage/'.$company->logo_path) }}" alt="LOGO">
            @endif
        </div>
        <div class="doc-company">
            <div class="doc-company-name">{{ $company->company_name ?? '' }}</div>
            <div class="doc-company-en">{{ $company?->brand_name ?? '' }}</div>
            <div class="doc-contact">
                <span>地址：{{ $company->address ?? '' }}</span>
                <span>电话：{{ $company->phone ?? '' }}</span>
                <span>税号：{{ $company->tax_number ?? '' }}</span>
                <span>开户行：{{ $company->bank_name ?? '' }}</span>
                <span>账号：{{ $company->bank_account ?? '' }}</span>
            </div>
        </div>
    </div>

    <div class="doc-title">财 务 报 表</div>
    <div class="doc-subtitle">FINANCIAL REPORT</div>
    <hr class="doc-rule">

    <div class="doc-meta">
        <div>统计区间：<strong>{{ $from }} 至 {{ $to }}</strong></div>
        <div class="right">出具单位：{{ $company->company_name ?? '' }}</div>
    </div>

    <table class="doc-table" style="margin-top:10px">
        <tbody>
            <tr><td style="width:34%">收入合计</td><td style="font-weight:700;color:#059669">{{ $fmt($income) }}</td></tr>
            <tr><td>支出合计</td><td style="font-weight:700;color:#e11d48">{{ $fmt($expense) }}</td></tr>
            <tr><td style="font-weight:700">利润（收入 − 支出）</td><td style="font-weight:700">{{ $fmt($profit) }}</td></tr>
        </tbody>
    </table>

    <div class="section" style="margin-top:12px">
        <div class="doc-sec-title"><span class="t">支出构成（按类别）</span><span class="line"></span></div>
        <table class="doc-table">
            <thead><tr><th>类别</th><th style="width:160px">金额</th></tr></thead>
            <tbody>
                @forelse($expenseByCat as $cat => $amt)
                    <tr><td>{{ \App\Models\PurchaseRecord::$categoryLabels[$cat] ?? $cat }}</td><td>{{ $fmt($amt) }}</td></tr>
                @empty
                    <tr><td colspan="2" style="text-align:center;color:#9ca3af">（无）</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section" style="margin-top:12px">
        <div class="doc-sec-title"><span class="t">销售收入明细</span><span class="line"></span></div>
        <table class="doc-table">
            <thead><tr><th style="width:90px">日期</th><th>客户</th><th>订单</th><th style="width:120px">金额</th></tr></thead>
            <tbody>
                @forelse($sales as $s)
                    <tr><td>{{ $s->record_date?->format('Y-m-d') ?? '—' }}</td><td>{{ $s->customer?->name ?? '—' }}</td><td>{{ $s->order?->order_no ?? '—' }}</td><td>{{ $fmt($s->amount) }}</td></tr>
                @empty
                    <tr><td colspan="4" style="text-align:center;color:#9ca3af">（无）</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section" style="margin-top:12px">
        <div class="doc-sec-title"><span class="t">支出明细</span><span class="line"></span></div>
        <table class="doc-table">
            <thead><tr><th style="width:90px">日期</th><th>类别</th><th>对象</th><th>项目</th><th style="width:120px">金额</th></tr></thead>
            <tbody>
                @forelse($expenses as $e)
                    <tr><td>{{ $e->record_date?->format('Y-m-d') ?? '—' }}</td><td>{{ $e->categoryLabel() }}</td><td>{{ $e->supplier ?? '—' }}</td><td>{{ $e->product_name }}</td><td>{{ $fmt($e->total) }}</td></tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;color:#9ca3af">（无）</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section" style="margin-top:12px">
        <div class="doc-sec-title"><span class="t">生产消耗明细（仅扣库存，不计入利润）</span><span class="line"></span></div>
        <table class="doc-table">
            <thead><tr><th style="width:90px">日期</th><th>原料</th><th style="width:90px">数量</th><th style="width:60px">单位</th></tr></thead>
            <tbody>
                @forelse($consumptions as $c)
                    <tr><td>{{ $c->record_date?->format('Y-m-d') ?? '—' }}</td><td>{{ $c->product_name }}</td><td>{{ $c->qty }}</td><td>{{ $c->unit ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="4" style="text-align:center;color:#9ca3af">（无）</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="doc-issuer">— 本报表由 {{ $company->company_name ?? '' }} 出具，数据以系统记账记录为准 —</div>
</div>
</body>
</html>
