<?php

namespace App\Livewire\Mobile;

use App\Livewire\Dashboard;
use Illuminate\View\View;
use Livewire\Attributes\Layout;

/**
 * v4.0.0 手机首页。
 *
 * 只复用 Dashboard 已有的只读汇总结果（parent::render() 返回的数据），
 * 换成手机专属的轻量入口视图。不覆写任何业务方法、不新增查询、不改桌面首页。
 */
#[Layout('layouts.mobile')]
class Home extends Dashboard
{
    /** v5.2.0：手机首页「库存速览」折叠态；只控制展示，默认收起，不触碰任何查询口径。 */
    public bool $stockCardOpen = false;

    /** 翻转库存速览卡片展开态，无其他副作用。 */
    public function toggleStockCard(): void
    {
        $this->stockCardOpen = !$this->stockCardOpen;
    }

    /**
     * 复用桌面首页的数据计算，仅替换视图。
     *
     * Dashboard::render() 已计算今日待办 / 关键数字；这里 getData() 透传，
     * 手机视图只展示入口卡与待办提示，不重复任何查询口径。
     */
    public function render(): View
    {
        $dashboardView = parent::render();

        return view('mobile.home', $dashboardView->getData());
    }
}
