<?php

namespace App\Livewire;

class Orders extends ModulePlaceholder
{
    public function mount(): void
    {
        $this->title = '订单跟进';
        $this->icon = 'queue-list';
        $this->description = '订单状态全流程跟踪（已发货 → 已对账 → 已结款），订单与对应文件自动关联，并提供进度提醒功能。';
    }
}
