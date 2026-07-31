@php
$__print = ($doc->data['print'] ?? []);
$__paper = strtoupper((string) ($__print['paper_size'] ?? 'A4'));
$__marginKey = $__print['margin'] ?? 'standard';
$__marginMap = ['standard' => '12mm 12mm 14mm 12mm', 'narrow' => '8mm', 'wide' => '16mm'];
$__pageMargin = $__marginMap[$__marginKey] ?? $__marginMap['standard'];
$__sizeMap = ['A4' => 'A4', 'A5' => 'A5', 'LETTER' => 'Letter'];
$__pageSize = $__sizeMap[$__paper] ?? 'A4';
$__wrapMap = ['A4' => '210mm', 'A5' => '148mm', 'LETTER' => '216mm'];
$__wrapWidth = $__wrapMap[$__paper] ?? '210mm';
@endphp
<style>
    @page { size: {{ $__pageSize }}; margin: {{ $__pageMargin }}; }
    * { box-sizing: border-box; }
    html, body {
        margin: 0; padding: 0;
        font-family: 'PingFang SC', 'Microsoft YaHei', 'Noto Sans SC', sans-serif;
        color: #1f2937; font-size: 11px; line-height: 1.5;
    }
    .doc-wrap { max-width: {{ $__wrapWidth }}; margin: 0 auto; background: #ffffff; }

    /* 屏幕预览：让纸张像一张纸浮在浅灰背景上 */
    @media screen {
        body { background: #eef1f6; }
        .doc-wrap { box-shadow: 0 8px 30px rgba(15, 23, 42, .10); margin: 22px auto 40px; min-height: 60vh; }
    }

    /* 表头 */
    .doc-header { display: flex; align-items: center; gap: 10px; padding: 4px 0 6px; }
    .doc-logo img { height: 38px; object-fit: contain; }
    .doc-company-name { font-size: 16px; font-weight: 800; color: #111827; }
    .doc-company-en { font-size: 10px; color: #6b7280; letter-spacing: .5px; }
    .doc-contact { margin-top: 2px; font-size: 9.5px; color: #4b5563; display: flex; flex-wrap: wrap; gap: 3px 14px; }
    /* 自定义页眉标语 */
    .doc-header-note { text-align: center; font-size: 9.5px; color: #6b7280; letter-spacing: 1px; margin: 1px 0 8px; }

    .doc-title { text-align: center; font-size: 20px; font-weight: 800; letter-spacing: 4px; margin: 6px 0 2px; color: #111827; }
    .doc-subtitle { text-align: center; font-size: 10px; color: #9ca3af; letter-spacing: 2px; margin-bottom: 4px; }
    .doc-rule { height: 2.5px; background: linear-gradient(90deg, #2451eb, #6088fa); border: 0; margin: 4px 0 10px; border-radius: 2px; }

    .doc-meta { display: flex; justify-content: space-between; font-size: 11px; margin-bottom: 8px; }
    .doc-meta .right { text-align: right; }
    .doc-meta div span, .doc-meta div { line-height: 1.75; }

    .section { margin-bottom: 8px; }
    .section-title { font-weight: 700; color: #2451eb; border-left: 3px solid #2451eb; padding-left: 6px; margin-bottom: 5px; font-size: 12px; }

    table.doc-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    table.doc-table th { background: #2451eb; color: #fff; padding: 5px 6px; text-align: left; font-weight: 600; }
    table.doc-table td { border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: top; }
    table.doc-table tfoot td { font-weight: 700; background: #eff5ff; }

    .total-row { display: flex; justify-content: flex-end; gap: 24px; margin-top: 6px; font-size: 12px; }
    .total-row .amount { font-weight: 800; color: #2451eb; font-size: 14px; }

    .remark { font-size: 10.5px; color: #4b5563; white-space: pre-wrap; }

    /* 落款签章区 */
    .sign-grid { display: flex; justify-content: space-between; margin-top: 20px; gap: 24px; }
    .sign-box { position: relative; flex: 1; }
    .sign-label { font-size: 11px; color: #374151; margin-bottom: 18px; min-height: 18px; }
    .sign-line { border-top: 1px solid #374151; padding-top: 3px; font-size: 10px; color: #6b7280; }

    /* 印章：绝对定位覆盖在供方签名区上方，不影响布局流 */
    .stamp { position: absolute; bottom: 0; right: 0; height: 95px; opacity: .92; z-index: 1; }

    /* 章节标题分隔线 */
    .doc-sec-title { display: flex; align-items: baseline; gap: 8px; font-weight: 700; color: #1f2937; font-size: 12px; margin: 12px 0 5px; }
    .doc-sec-title .t { white-space: nowrap; }
    .doc-sec-title .line { flex: 1 1 auto; border-bottom: 1px solid #cbd5e1; transform: translateY(-4px); }

    /* 落款 */
    .doc-issuer { text-align: center; color: #9ca3af; font-size: 10px; letter-spacing: 1px; margin-top: 18px; }

    /* 双栏信息块 */
    .dual-meta { display: flex; gap: 14px; font-size: 10.5px; margin: 8px 0; }
    .dual-meta .col { flex: 1; border: 1px solid #d1d5db; padding: 6px 8px; }
    .dual-meta .col .h { font-weight: 700; color: #374151; margin-bottom: 3px; }
    .dual-meta .col div { line-height: 1.65; }

    .capital { font-weight: 800; color: #111827; }
    .num-cn { font-size: 12px; }

    /* 多页时重要区块不跨页断裂 */
    .sign-grid, .doc-issuer, .section, .dual-meta, table.doc-table { break-inside: avoid; page-break-inside: avoid; }
    table.doc-table thead { display: table-header-group; }

    @media print {
        .no-print { display: none !important; }
        .print-toolbar { display: none !important; }

        /* 强制浅色 */
        html.dark, html.dark body, html.dark .doc-wrap { background: #ffffff !important; color: #1f2937 !important; }
        html.dark .doc-title,
        html.dark .company-name,
        html.dark .doc-subtitle,
        html.dark .doc-meta,
        html.dark .section-title { color: #111827 !important; }
        html.dark .doc-contact,
        html.dark .company-en,
        html.dark .header-note { color: #4b5563 !important; }
        html.dark table.doc-table td { color: #1f2937 !important; border-color: #d1d5db !important; }
        html.dark table.doc-table tfoot td { background: #eff5ff !important; }

        /* 保留品牌色条、表头底色、印章与 LOGO 的真实颜色 */
        img,
        .doc-rule,
        table.doc-table th,
        .stamp,
        .doc-logo img { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
