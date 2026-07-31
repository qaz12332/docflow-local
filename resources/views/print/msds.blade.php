@php $data = $doc->data ?? []; @endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>安全资料表 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">安 全 资 料 表</div>
    <div class="doc-subtitle">SAFETY DATA SHEET</div>
    <hr class="doc-rule">

    <div style="text-align:center;margin:6px 0 4px">
        <div style="font-size:17px;font-weight:800;color:#111827">{{ $data['prod_cn'] ?? '' }}</div>
        <div style="font-size:11px;color:#6b7280;letter-spacing:1px">{{ $data['prod_en'] ?? '' }}</div>
    </div>

    <div class="doc-meta" style="justify-content:center;gap:28px">
        <div>文件编号：{{ $doc->doc_no ?: ($data['file_no'] ?? '') }}</div>
        <div>版本：{{ $data['version'] ?? '' }}</div>
        <div>生效日期：{{ $data['effective_date'] ?? '' }}</div>
        <div>制定单位：{{ $company->company_name ?? '' }}</div>
    </div>

    <div class="doc-sec-title"><span class="t">一、物品与厂商资料</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th style="width:30%">项目</th><th>内容</th></tr></thead>
        <tbody>
            @forelse(($data['msds_items'] ?? []) as $r)
                <tr><td>{{ $r['item'] ?? '' }}</td><td>{{ $r['content'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="2" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">二、危害辨识数据</span><span class="line"></span></div>
    <div class="remark">{{ $data['hazard_class'] ?? '' }}</div>
    <table class="doc-table" style="margin-top:8px">
        <thead><tr><th style="width:30%">项目</th><th>内容</th></tr></thead>
        <tbody>
            <tr><td>警示语</td><td>{{ $data['signal_word'] ?? '' }}</td></tr>
            <tr><td>象征符号</td><td>{{ $data['symbol'] ?? '' }}</td></tr>
        </tbody>
    </table>
    <div class="remark" style="margin-top:8px">{{ $data['hazard_msgs'] ?? '' }}</div>
    @if(!empty($data['precautions']))
    <div class="remark" style="margin-top:6px"><strong>危害防范措施：</strong>{{ $data['precautions'] }}</div>
    @endif

    <div class="doc-sec-title"><span class="t">三、成分辨识资料</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th>成分名称</th><th>同义名称</th><th>浓度范围（%）</th><th>CAS No.</th></tr></thead>
        <tbody>
            @forelse(($data['components'] ?? []) as $r)
                <tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['syn'] ?? '' }}</td><td>{{ $r['conc'] ?? '' }}</td><td>{{ $r['cas'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="4" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">四、急救措施</span><span class="line"></span></div>
    <div class="remark">{{ $data['first_aid'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">五、灭火措施</span><span class="line"></span></div>
    <div class="remark">{{ $data['fire'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">六、泄漏处理方法</span><span class="line"></span></div>
    <div class="remark">{{ $data['spill'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">七、安全处置与储存方法</span><span class="line"></span></div>
    <div class="remark">{{ $data['handling'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">八、暴露预防措施</span><span class="line"></span></div>
    <div class="remark">{{ $data['exposure'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">九、物理及化学性质</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th style="width:40%">项目</th><th>数值</th></tr></thead>
        <tbody>
            @forelse(($data['physchem'] ?? []) as $r)
                <tr><td>{{ $r['item'] ?? '' }}</td><td>{{ $r['value'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="2" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">十、安定性及反应性</span><span class="line"></span></div>
    <div class="remark">{{ $data['stability'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">十一、毒性资料</span><span class="line"></span></div>
    <div class="remark">{{ $data['toxicity'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">十二、生态资料</span><span class="line"></span></div>
    <div class="remark">{{ $data['eco'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">十三、废弃处置方法</span><span class="line"></span></div>
    <div class="remark">{{ $data['disposal'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">十四、运送资料</span><span class="line"></span></div>
    <table class="doc-table">
        <tbody>
            <tr><td style="width:30%;border:1px solid #d1d5db">运输危害分类</td><td>{{ $data['transport_class'] ?? '' }}</td></tr>
            <tr><td style="border:1px solid #d1d5db">包装分类</td><td>{{ $data['transport_pkg'] ?? '' }}</td></tr>
            <tr><td style="border:1px solid #d1d5db">海洋污染物</td><td>{{ $data['transport_marine'] ?? '' }}</td></tr>
            <tr><td style="border:1px solid #d1d5db">特殊运送方法及注意事项</td><td>{{ $data['transport_note'] ?? '' }}</td></tr>
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">十五、法规资料</span><span class="line"></span></div>
    <div class="remark">{{ $data['regulatory'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">十六、其它数据</span><span class="line"></span></div>
    <div class="remark">{{ $data['references'] ?? '' }}</div>
    <div class="remark" style="margin-top:6px">制表单位：{{ $company->company_name ?? '' }}　制表日期：{{ $data['effective_date'] ?? '' }}　版本：{{ $data['version'] ?? '' }}</div>

    <div class="doc-issuer">— 由 {{ $company->company_name ?? '' }} 制定，未经授权不得复制或传播 —</div>
</div>
</body>
</html>
