@php $data = $doc->data ?? []; @endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>产品数据表 {{ $doc->doc_no }}</title>
    @include('print._styles')
</head>
<body>
<div class="doc-wrap">
    @include('print._toolbar', ['docNo' => $doc->doc_no])
    @include('print._letterhead', ['company' => $company])

    <div class="doc-title">产 品 数 据 表</div>
    <div class="doc-subtitle">PRODUCT DATA SHEET</div>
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

    <div class="doc-sec-title"><span class="t">一、简介</span><span class="line"></span></div>
    <div class="remark">{{ $data['intro'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">二、镀层特点</span><span class="line"></span></div>
    <div class="remark">{{ $data['features'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">三、药液组成及操作条件</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th>操作项目</th><th>范围</th><th>标准</th></tr></thead>
        <tbody>
            @forelse(($data['conditions'] ?? []) as $r)
                <tr><td>{{ $r['project'] ?? '' }}</td><td>{{ $r['range'] ?? '' }}</td><td>{{ $r['standard'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="3" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title" style="margin-top:14px"><span class="t">3.1 开缸物料明细</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th>物料名称</th><th>开缸用量</th><th>存放稳定期</th></tr></thead>
        <tbody>
            @forelse(($data['startup_materials'] ?? []) as $r)
                <tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['amount'] ?? '' }}</td><td>{{ $r['shelf'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="3" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title" style="margin-top:14px"><span class="t">3.2 配槽及补充物料明细</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th>物料名称</th><th>补充量</th><th>存放稳定期</th></tr></thead>
        <tbody>
            @forelse(($data['replenish_materials'] ?? []) as $r)
                <tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['amount'] ?? '' }}</td><td>{{ $r['shelf'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="3" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">四、设备</span><span class="line"></span></div>
    <div class="remark">{{ $data['equipment'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">五、建浴步骤</span><span class="line"></span></div>
    <div class="remark">{{ $data['bath_steps'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">六、药液补充及维护</span><span class="line"></span></div>
    <div class="remark">{{ $data['maintenance'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">七、包装</span><span class="line"></span></div>
    <table class="doc-table">
        <thead><tr><th>物料名称</th><th>包装规格</th></tr></thead>
        <tbody>
            @forelse(($data['packaging'] ?? []) as $r)
                <tr><td>{{ $r['name'] ?? '' }}</td><td>{{ $r['spec'] ?? '' }}</td></tr>
            @empty
                <tr><td colspan="2" style="text-align:center;color:#9ca3af">（无）</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-sec-title"><span class="t">八、存储和处理</span><span class="line"></span></div>
    <div class="remark">{{ $data['storage'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">九、异常处理</span><span class="line"></span></div>
    <div class="remark">{{ $data['troubleshooting'] ?? '' }}</div>

    <div class="doc-sec-title"><span class="t">十、技术支持</span><span class="line"></span></div>
    <div class="remark">{{ $data['tech_support'] ?? '' }}</div>

    <div class="doc-issuer">— 由 {{ $company->company_name ?? '' }} 制定，未经授权不得复制或传播 —</div>
</div>
</body>
</html>
