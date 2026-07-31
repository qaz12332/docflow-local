<div class="print-toolbar no-print">
    <div>
        <a href="{{ url('/documents') }}" class="tb-btn">← 返回列表</a>
        <span class="tb-title">{{ $docNo ?? '' }}</span>
    </div>
    <div class="flex items-center gap-2">
        @if(isset($doc) && $doc->id)
            <a href="{{ route('documents.email', $doc->id) }}" class="tb-btn tb-primary">✉ 发邮件</a>
        @endif
        <button onclick="window.print()" class="tb-btn tb-primary">🖨 打印 / 保存为 PDF</button>
    </div>
</div>
