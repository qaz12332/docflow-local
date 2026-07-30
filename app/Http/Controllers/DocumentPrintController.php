<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Document;
use Illuminate\Http\Request;

class DocumentPrintController extends Controller
{
    /**
     * 渲染独立 A4 打印页（用于浏览器打印 / 另存为 PDF）。
     */
    public function show(Request $request, int $id)
    {
        $doc = Document::findOrFail($id);
        $company = CompanySetting::current();

        $typeMeta = config("document_types.types.{$doc->type}", []);
        $stampKey = $typeMeta['stamp'] ?? null;
        $stampPath = $stampKey ? (config("document_types.stamps.{$stampKey}") ?? null) : null;
        $stampUrl = $stampPath ? asset('storage/' . $stampPath) : null;

        $view = $typeMeta['print_view'] ?? 'print.quotation';

        return view($view, compact('doc', 'company', 'stampUrl'));
    }
}
