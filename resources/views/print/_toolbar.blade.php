<div class="print-toolbar no-print">
    <div>
        <a href="{{ url('/documents') }}" class="tb-btn">← 返回列表</a>
        <span class="tb-title">{{ $docNo ?? '' }}</span>
    </div>
    <button onclick="window.print()" class="tb-btn tb-primary">🖨 打印 / 保存为 PDF</button>
</div>
