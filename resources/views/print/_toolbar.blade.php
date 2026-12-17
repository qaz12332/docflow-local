<div class="print-toolbar no-print">
    <div class="print-toolbar-main">
        <a href="{{ url('/documents') }}" class="tb-btn">← 返回列表</a>
        <span class="tb-title">{{ $docNo ?? '' }}</span>
    </div>
    {{-- v4.0.0：手机屏幕预览时按钮换行、加大触控区（打印时整条工具栏隐藏） --}}
    <div class="print-toolbar-actions flex flex-wrap items-center gap-2">
        @if(isset($doc) && $doc->id)
            <a href="{{ route('documents.email', $doc->id) }}" class="tb-btn tb-primary">✉ 发邮件</a>
        @endif
        <button onclick="window.print()" class="tb-btn tb-primary">🖨 打印 / 保存为 PDF</button>
    </div>
</div>
