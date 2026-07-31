@php
$__print = ($doc->data['print'] ?? []);
$__paper = strtoupper((string) ($__print['paper_size'] ?? 'A4'));
$__marginKey = $__print['margin'] ?? 'standard';
$__marginMap = ['standard' => '14mm 14mm 16mm 14mm', 'narrow' => '10mm', 'wide' => '18mm'];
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
        color: #1f2937; font-size: 12px; line-height: 1.6;
    }
    .doc-wrap { max-width: {{ $__wrapWidth }}; margin: 0 auto; background: #ffffff; }

    /* 屏幕预览：让纸张像一张纸浮在浅灰背景上，便于直观感知所选纸张尺寸 */
    @media screen {
        body { background: #eef1f6; }
        .doc-wrap { box-shadow: 0 8px 30px rgba(15, 23, 42, .10); margin: 22px auto 40px; min-height: 60vh; }
    }

    /* 表头 */
    .doc-header { display: flex; align-items: center; gap: 14px; padding: 6px 0 10px; }
    .doc-logo img { height: 46px; object-fit: contain; }
    .doc-company-name { font-size: 18px; font-weight: 800; color: #111827; }
    .doc-company-en { font-size: 11px; color: #6b7280; letter-spacing: .5px; }
    .doc-contact { margin-top: 4px; font-size: 10.5px; color: #4b5563; display: flex; flex-wrap: wrap; gap: 4px 18px; }
    /* 自定义页眉标语（可选，显示在信头与文档标题之间） */
    .doc-header-note { text-align: center; font-size: 10.5px; color: #6b7280; letter-spacing: 1px; margin: 2px 0 12px; }

    .doc-title { text-align: center; font-size: 24px; font-weight: 800; letter-spacing: 4px; margin: 10px 0 4px; color: #111827; }
    .doc-subtitle { text-align: center; font-size: 11px; color: #9ca3af; letter-spacing: 2px; margin-bottom: 8px; }
    .doc-rule { height: 3px; background: linear-gradient(90deg, #2451eb, #6088fa); border: 0; margin: 6px 0 14px; border-radius: 2px; }

    .doc-meta { display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 12px; }
    .doc-meta .right { text-align: right; }
    .doc-meta div span, .doc-meta div { line-height: 1.9; }

    .section { margin-bottom: 14px; }
    .section-title { font-weight: 700; color: #2451eb; border-left: 4px solid #2451eb; padding-left: 8px; margin-bottom: 8px; font-size: 13px; }

    table.doc-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
    table.doc-table th { background: #2451eb; color: #fff; padding: 7px 8px; text-align: left; font-weight: 600; }
    table.doc-table td { border: 1px solid #d1d5db; padding: 6px 8px; vertical-align: top; }
    table.doc-table tfoot td { font-weight: 700; background: #eff5ff; }

    .total-row { display: flex; justify-content: flex-end; gap: 30px; margin-top: 10px; font-size: 13px; }
    .total-row .amount { font-weight: 800; color: #2451eb; font-size: 16px; }

    .remark { font-size: 11.5px; color: #4b5563; white-space: pre-wrap; }

    .sign-grid { display: flex; justify-content: space-between; margin-top: 34px; gap: 30px; }
    .sign-box { flex: 1; }
    .sign-label { font-size: 12px; color: #374151; margin-bottom: 34px; min-height: 20px; }
    .sign-line { border-top: 1px solid #374151; padding-top: 4px; font-size: 11px; color: #6b7280; }

    .stamp { height: 110px; opacity: .92; margin-bottom: 4px; }

    /* 章节标题 + 分隔线（与真实模板一致：一、标题 ────────） */
    .doc-sec-title { display: flex; align-items: baseline; gap: 10px; font-weight: 700; color: #1f2937; font-size: 14px; margin: 18px 0 8px; }
    .doc-sec-title .t { white-space: nowrap; }
    .doc-sec-title .line { flex: 1 1 auto; border-bottom: 1px solid #cbd5e1; transform: translateY(-5px); }

    /* 落款（"由 东莞优镀… 出具 / 制定"） */
    .doc-issuer { text-align: center; color: #9ca3af; font-size: 11px; letter-spacing: 1px; margin-top: 28px; }

    /* 双栏信息块（对账单双方表头） */
    .dual-meta { display: flex; gap: 18px; font-size: 11.5px; margin: 12px 0; }
    .dual-meta .col { flex: 1; border: 1px solid #d1d5db; padding: 8px 10px; }
    .dual-meta .col .h { font-weight: 700; color: #374151; margin-bottom: 4px; }
    .dual-meta .col div { line-height: 1.8; }

    .capital { font-weight: 800; color: #111827; }
    .num-cn { font-size: 13px; }

    /* 多页时重要区块不跨页断裂 */
    .sign-grid, .doc-issuer, .section, .dual-meta, table.doc-table { break-inside: avoid; page-break-inside: avoid; }
    /* 表头在多页自动重复（thead 默认行为，显式声明以防被覆盖） */
    table.doc-table thead { display: table-header-group; }

    @media print {
        .no-print { display: none !important; }
        .print-toolbar { display: none !important; }
        /* @page 的 size/margin 由顶部动态规则统一控制，此处不再覆盖 */

        /* 强制浅色：若页面以深色模式进入打印，确保白底黑字、可读 */
        html.dark, html.dark body, html.dark .doc-wrap { background: #ffffff !important; color: #1f2937 !important; }
        html.dark .doc-title,
        html.dark .doc-company-name,
        html.dark .doc-subtitle,
        html.dark .doc-meta,
        html.dark .section-title { color: #111827 !important; }
        html.dark .doc-contact,
        html.dark .doc-company-en,
        html.dark .doc-header-note { color: #4b5563 !important; }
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
