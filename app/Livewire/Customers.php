<?php

namespace App\Livewire;

class Customers extends ModulePlaceholder
{
    public function mount(): void
    {
        $this->title = '客户管理';
        $this->icon = 'user-group';
        $this->description = '录入客户基本信息并分类管理，关联历史交易与沟通记录，支持客户标签与分级管理。';
    }
}
