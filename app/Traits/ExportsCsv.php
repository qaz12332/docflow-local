<?php

namespace App\Traits;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 列表 CSV 导出辅助：统一 UTF-8 BOM（Excel 中文不乱码）+ 字段转义。
 * 供 Customers / Orders / Ledger / Files 等列表组件复用。
 */
trait ExportsCsv
{
    /**
     * 转义单个 CSV 字段：双引号翻倍，含逗号/引号/换行时用双引号包裹。
     */
    protected function csvField(mixed $value): string
    {
        $v = str_replace('"', '""', (string) ($value ?? ''));
        if (preg_match('/[",\n\r]/', $v)) {
            $v = '"' . $v . '"';
        }
        return $v;
    }

    /**
     * 生成并流式下载 CSV。
     *
     * @param  string  $filename  下载文件名（含 .csv）
     * @param  array<int,string>  $headers  中文表头
     * @param  array<int,array<int,mixed>>  $rows  数据行（每行为字段数组，顺序与表头一致）
     */
    protected function csvResponse(string $filename, array $headers, array $rows): StreamedResponse
    {
        $csv = "\xEF\xBB\xBF"; // UTF-8 BOM
        $csv .= implode(',', array_map([$this, 'csvField'], $headers)) . "\n";
        foreach ($rows as $row) {
            $csv .= implode(',', array_map([$this, 'csvField'], $row)) . "\n";
        }

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, $filename);
    }
}
