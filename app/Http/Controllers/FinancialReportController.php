<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\ConsumptionRecord;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Http\Request;

class FinancialReportController extends Controller
{
    /**
     * 渲染独立 A4 财务报表打印页（用于浏览器打印 / 另存为 PDF）。
     * 口径：收入 = 销售收入；支出 = 全部采购/花费（按分类）；利润 = 收入 − 支出。
     * 生产消耗只扣库存、不计入利润，故仅作明细展示。
     */
    public function print(Request $request)
    {
        $from = $request->get('from') ?: now()->startOfMonth()->format('Y-m-d');
        $to = $request->get('to') ?: now()->format('Y-m-d');

        $company = CompanySetting::current();

        $income = (float) SalesRecord::whereBetween('record_date', [$from, $to])->sum('amount');
        $expenseByCat = PurchaseRecord::whereBetween('record_date', [$from, $to])
            ->get()
            ->groupBy('category')
            ->map(fn ($g) => (float) $g->sum('total'))
            ->toArray();
        $expense = (float) array_sum($expenseByCat);
        $profit = $income - $expense;

        $sales = SalesRecord::with(['customer', 'order'])
            ->whereBetween('record_date', [$from, $to])
            ->orderByDesc('record_date')->orderByDesc('id')->get();
        $expenses = PurchaseRecord::whereBetween('record_date', [$from, $to])
            ->orderByDesc('record_date')->orderByDesc('id')->get();
        $consumptions = ConsumptionRecord::whereBetween('record_date', [$from, $to])
            ->orderByDesc('record_date')->orderByDesc('id')->get();

        $docNo = "财务区间 {$from} ~ {$to}";
        $stampUrl = null;

        return view('print.financial-report', compact(
            'company', 'from', 'to', 'income', 'expense', 'profit', 'expenseByCat',
            'sales', 'expenses', 'consumptions', 'docNo', 'stampUrl'
        ));
    }
}
