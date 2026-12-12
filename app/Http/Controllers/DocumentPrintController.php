<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Document;
use App\Support\SealResolver;
use Illuminate\Http\Request;

class DocumentPrintController extends Controller
{
    /**
     * 渲染独立 A4 打印页（用于浏览器打印 / 另存为 PDF）。
     *
     * 取章统一走 SealResolver：
     * - 新单据读 data.seal 快照（本次用章/不加章）；
     * - 历史单据无快照回退 config 旧路径，盖章效果与升级前逐字一致。
     */
    public function show(Request $request, int $id)
    {
        $doc = Document::findOrFail($id);
        $company = CompanySetting::current();

        $typeMeta = config("document_types.types.{$doc->type}", []);
        $stampRelativePath = SealResolver::relativePath($doc);
        $stampUrl = $stampRelativePath ? asset('storage/' . $stampRelativePath) : null;

        $view = $typeMeta['print_view'] ?? 'print.quotation';

        return view($view, compact('doc', 'company', 'stampUrl'));
    }
}
