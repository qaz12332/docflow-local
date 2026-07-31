<?php

namespace App\Console\Commands;

use App\Services\DocumentPdf;
use Illuminate\Console\Command;

class InstallPdfFont extends Command
{
    protected $signature = 'app:install-pdf-font';
    protected $description = '生成邮件 PDF 所需的中文字体缓存（ArialUnicode .ufm），需较高内存，建议在部署/构建时执行一次';

    public function handle(): int
    {
        /** @var DocumentPdf $svc */
        $svc = app(DocumentPdf::class);
        $svc->ensureFontInstalled();
        $this->info('PDF 中文字体缓存已生成：' . storage_path('fonts'));

        return self::SUCCESS;
    }
}
