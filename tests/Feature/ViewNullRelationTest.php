<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewNullRelationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 采购订单允许 customer_id 为空（供应商模式），其列表/仪表盘/记账页渲染时
     * 必须安全处理「关系为 null」的情况，否则会 Attempt to read property on null 崩溃。
     * 这是 v0.8.21 修复的 3 处显示崩溃的回归测试。
     */
    public function test_空客户采购订单不导致页面崩溃(): void
    {
        // 一条无客户的采购订单（草稿）
        Order::create([
            'order_no' => 'CG-2026-0001',
            'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_DRAFT,
            'total_amount' => 0,
        ]);

        // 一笔无客户、无订单的销售收入记录（极端历史数据）
        SalesRecord::create([
            'record_date' => '2026-08-02',
            'amount' => 123,
        ]);

        // 仪表盘（首页）渲染
        $this->get('/')->assertOk();
        // 订单列表渲染
        $this->get('/orders')->assertOk();
        // 记账页（含销售收入表格）渲染
        $this->get('/ledger')->assertOk();
    }
}
