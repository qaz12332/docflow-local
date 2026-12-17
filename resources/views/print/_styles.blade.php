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
{{-- v4.0.0：让工具栏的安全区 padding 在 iPhone 上真正生效（只影响屏幕预览，打印样式不变） --}}
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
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
    /* 文档主色：沉稳商务深蓝（集中管理，改这里即可全局换色） */
    :root {
        --doc-brand: #2b4a6f;        /* 主色：深蓝，沉稳不跳脱 */
        --doc-brand-2: #6f8bad;      /* 渐变末端，柔和过渡 */
        --doc-brand-soft: #eaf0f6;   /* 浅色底纹（表尾等） */
    }

    .doc-rule { height: 2.5px; background: linear-gradient(90deg, var(--doc-brand), var(--doc-brand-2)); border: 0; margin: 4px 0 10px; border-radius: 2px; }

    .doc-meta { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 30px; font-size: 11px; margin-bottom: 10px; }
    .doc-meta > div { line-height: 1.7; }
    .doc-meta .right { text-align: right; }

    .section { margin-bottom: 8px; }
    .section-title { font-weight: 700; color: var(--doc-brand); border-left: 3px solid var(--doc-brand); padding-left: 6px; margin-bottom: 5px; font-size: 12px; }

    table.doc-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    table.doc-table th { background: var(--doc-brand); color: #fff; padding: 5px 6px; text-align: left; font-weight: 600; }
    table.doc-table td { border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: top; }
    table.doc-table tfoot td { font-weight: 700; background: var(--doc-brand-soft); }

    .total-row { display: flex; justify-content: flex-end; gap: 24px; margin-top: 6px; font-size: 12px; }
    .total-row .amount { font-weight: 800; color: var(--doc-brand); font-size: 14px; }

    .remark { font-size: 10.5px; color: #4b5563; white-space: pre-wrap; }

    /* 落款签章区 */
    .sign-grid { display: flex; justify-content: space-between; margin-top: 20px; gap: 24px; }
    .sign-box { position: relative; flex: 1; }
    .sign-label { font-size: 11px; color: #374151; margin-bottom: 18px; min-height: 18px; }
    .sign-line { border-top: 1px solid #374151; padding-top: 3px; font-size: 10px; color: #6b7280; }

    /* 印章：居中叠加在供方（我方公司）签名区正上方，呈盖章效果，不影响布局流 */
    .stamp { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-8deg); height: 92px; opacity: .9; z-index: 1; pointer-events: none; }

    /* 章节标题分隔线 */
    .doc-sec-title { display: flex; align-items: baseline; gap: 8px; font-weight: 700; color: #1f2937; font-size: 12px; margin: 12px 0 5px; }
    .doc-sec-title .t { white-space: nowrap; }
    .doc-sec-title .line { flex: 1 1 auto; border-bottom: 1px solid #cbd5e1; transform: translateY(-4px); }

    /* 落款 */
    .doc-issuer { text-align: center; color: #9ca3af; font-size: 10px; letter-spacing: 1px; margin-top: 18px; }

    /* 屏幕预览工具栏（打印时隐藏） */
    .print-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 12px 4px; margin-bottom: 12px; border-bottom: 1px solid #e2e8f0; }
    .tb-btn { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #334155; text-decoration: none; cursor: pointer; }
    .tb-btn:hover { background: #f1f5f9; }
    .tb-primary { background: var(--doc-brand); border-color: var(--doc-brand); color: #fff; }
    .tb-primary:hover { background: #23415e; }
    .tb-title { font-weight: 700; color: #334155; }

    /* v4.0.0 手机屏幕预览：打印 / 保存为 PDF 按钮 ≥44px、≥16px、可换行、避开安全区。
       仅 @media screen 生效；@media print 中 .print-toolbar 仍整体隐藏，打印输出零影响。 */
    @media screen and (max-width: 767px) {
        .print-toolbar {
            flex-wrap: wrap;
            align-items: stretch;
            gap: 10px;
            padding: calc(10px + env(safe-area-inset-top)) calc(12px + env(safe-area-inset-right)) calc(10px + env(safe-area-inset-bottom)) calc(12px + env(safe-area-inset-left));
        }
        .print-toolbar-main,
        .print-toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            min-width: 0;
            max-width: 100%;
        }
        .print-toolbar .tb-btn {
            min-height: 44px;
            padding: 10px 14px;
            font-size: 16px;
            line-height: 1.3;
            white-space: normal;
        }
        .print-toolbar-actions .tb-btn {
            flex: 1 1 auto;
            justify-content: center;
            text-align: center;
        }
        .print-toolbar .tb-title {
            min-width: 0;
            overflow-wrap: anywhere;
        }
    }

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
        html.dark table.doc-table tfoot td { background: var(--doc-brand-soft) !important; }

        /* 保留品牌色条、表头底色、印章与 LOGO 的真实颜色 */
        img,
        .doc-rule,
        table.doc-table th,
        .stamp,
        .doc-logo img { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
