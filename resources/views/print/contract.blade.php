@php $data = $doc->data ?? []; @endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>销售合同 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">销 售 合 同</div>
    <div class="doc-subtitle">SALES CONTRACT</div>
    <hr class="doc-rule">

    @php
        $cust = $doc->customer;
        $custName = $data['party_a_name'] ?? ($cust?->name ?? '');
        $custAddr = $data['party_a_address'] ?? ($cust?->address ?? '');
        $custRep = $data['party_a_rep'] ?? ($cust?->contact_name ?? '');
    @endphp
    <div class="doc-meta">
        <div>
            甲方（客户）：{{ $custName }}<br>
            地址：{{ $custAddr }}<br>
            法定代表人 / 代表：{{ $custRep }}
        </div>
        <div class="right">
            合同编号：{{ $doc->doc_no }}<br>
            签订日期：{{ $doc->issued_date?->format('Y-m-d') ?? '' }}<br>
            乙方：{{ $company->company_name ?? '' }}
        </div>
    </div>

    <div class="section">
        <div class="doc-sec-title"><span class="t">一、标的及金额</span><span class="line"></span></div>
        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width:36px">序号</th>
                    <th>产品名称</th>
                    <th>规格</th>
                    <th style="width:60px">数量</th>
                    <th style="width:90px">单价</th>
                    <th style="width:100px">金额</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($data['items'] ?? []) as $i => $it)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $it['name'] ?? '' }}</td>
                        <td>{{ $it['spec'] ?? '' }}</td>
                        <td>{{ $it['qty'] ?? '' }}</td>
                        <td>{{ $it['price'] ?? '' }}</td>
                        <td>{{ $it['amount'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;color:#9ca3af">（无明细）</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" style="text-align:right">合同总金额（{{ $data['currency'] ?? '¥' }}）</td>
                    <td>{{ $data['total'] ?? '' }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="section">
        <div class="doc-sec-title"><span class="t">二、交货期</span><span class="line"></span></div>
        <div class="remark">{{ $data['delivery_term'] ?? '' }}</div>
    </div>
    <div class="section">
        <div class="doc-sec-title"><span class="t">三、付款方式</span><span class="line"></span></div>
        <div class="remark">{{ $data['payment'] == 'custom' ? ($data['payment_custom'] ?? '') : match($data['payment'] ?? '') { 'prepay_50' => '预付 50%', 'prepay_100' => '预付 100%（全款到账后发货）', 'monthly_30' => '月结 30 天', default => ($data['payment'] ?? '') } }}</div>
    </div>

    {{-- 法律条款（合并展示） --}}
    @php $clauses = $data['legal_clauses'] ?? ''; @endphp
    @if(!empty(trim($clauses)))
    <div class="section">{!! nl2br(e($clauses)) !!}</div>
    @else
    <div class="section">
        <div class="doc-sec-title"><span class="t">四、质量保证</span><span class="line"></span></div>
        <div class="remark">{{ $data['quality'] ?? '' }}</div>
    </div>
    <div class="section">
        <div class="doc-sec-title"><span class="t">五、违约责任</span><span class="line"></span></div>
        <div class="remark">{{ $data['breach'] ?? '' }}</div>
    </div>
    <div class="section">
        <div class="doc-sec-title"><span class="t">六、争议解决</span><span class="line"></span></div>
        <div class="remark">{{ $data['dispute'] ?? '' }}</div>
    </div>
    @if(!empty($data['other_terms']))
    <div class="section">
        <div class="doc-sec-title"><span class="t">七、其他约定</span><span class="line"></span></div>
        <div class="remark">{{ $data['other_terms'] ?? '' }}</div>
    </div>
    @endif
    @endif

    <div class="sign-grid">
        <div class="sign-box">
            <div class="sign-label">甲方（盖章）：{{ $custName }}</div>
            <div class="sign-line">代表签字：　　　　日期：</div>
        </div>
        <div class="sign-box">
            @if($stampUrl)<img src="{{ $stampUrl }}" class="stamp" alt="业务专用章">@endif
            <div class="sign-label">乙方（盖章）：{{ $company->company_name ?? '' }}</div>
            <div class="sign-line">代表签字：　　　　日期：</div>
        </div>
    </div>

    <div class="doc-issuer">— 本合同由 {{ $company->company_name ?? '' }} 制定 —</div>
</div>
</body>
</html>
