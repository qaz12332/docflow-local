<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Document;
use Dompdf\Dompdf;
use FontLib\Font;
use Illuminate\Support\Facades\View;

/**
 * 服务端生成文档 PDF（用于邮件附件）。
 *
 * 说明：现有打印模板用了 CSS Grid/Flex/CSS 变量，dompdf 支持很差，
 * 因此这里单独用「dompdf 安全」的排版（仅表格 + 写死品牌色 #2b4a6f）。
 * 中文字体需 ArialUnicode.ttf（22MB），首次渲染会解析并缓存 .ufm，
 * 后续只加载缓存并嵌入使用到的字形子集，无需重复解析大字体。
 */
class DocumentPdf
{
    public const FAMILY = 'arialunicode';

    private const SOURCE = 'fonts/ArialUnicode.ttf'; // resource_path 下

    private function sourcePath(): string
    {
        return resource_path(self::SOURCE);
    }

    private function storageTtf(): string
    {
        return storage_path('fonts/ArialUnicode.ttf');
    }

    /** dompdf 字体缓存文件名（与 setFontFamily 约定一致）。 */
    private function base(): string
    {
        return 'arialunicode_normal_' . md5($this->storageTtf());
    }

    /**
     * 确保字体缓存就位（.ufm + 副本 .ttf）。缺失则生成。
     */
    public function ensureFontInstalled(): void
    {
        $dir = storage_path('fonts');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $base = $this->base();
        $ufm = $dir . '/' . $base . '.ufm';
        $ttf = $dir . '/' . $base . '.ttf';
        if (file_exists($ufm) && file_exists($ttf)) {
            return;
        }

        // 解析 22MB 字体需要较高内存
        $prev = ini_get('memory_limit');
        ini_set('memory_limit', '1024M');

        if (! file_exists($this->storageTtf())) {
            copy($this->sourcePath(), $this->storageTtf());
        }
        $font = Font::load($this->storageTtf());
        $font->parse();
        $font->saveAdobeFontMetrics($ufm);
        $font->close();
        copy($this->storageTtf(), $ttf);

        ini_set('memory_limit', $prev);
    }

    /**
     * 渲染文档为 PDF 二进制串。
     */
    public function render(Document $doc): string
    {
        $this->ensureFontInstalled();

        $dir = storage_path('fonts');
        $dompdf = new Dompdf([
            'font_dir'     => $dir,
            'font_cache'   => $dir,
            'default_font' => self::FAMILY,
            'isRemoteEnabled' => true,
        ]);
        $dompdf->getFontMetrics()->setFontFamily(self::FAMILY, ['normal' => $this->base()]);

        $html = View::make('pdf.document', $this->viewData($doc))->render();
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * 拼装 PDF 视图数据（含本地绝对路径的 Logo / 印章，供 dompdf 嵌入）。
     */
    protected function viewData(Document $doc): array
    {
        $company = CompanySetting::current();
        $typeMeta = config("document_types.types.{$doc->type}", []);
        $stampKey = $typeMeta['stamp'] ?? null;
        $stampRel = $stampKey ? (config("document_types.stamps.{$stampKey}") ?? null) : null;

        $logoPath = null;
        if ($company && $company->logo_path) {
            $p = storage_path('app/public/' . $company->logo_path);
            if (file_exists($p)) {
                $logoPath = $p;
            }
        }
        $stampAbs = null;
        if ($stampRel) {
            $p = storage_path('app/public/' . $stampRel);
            if (file_exists($p)) {
                $stampAbs = $p;
            }
        }

        return compact('doc', 'company', 'stampAbs', 'logoPath');
    }
}
