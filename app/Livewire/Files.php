<?php

namespace App\Livewire;

class Files extends ModulePlaceholder
{
    public function mount(): void
    {
        $this->title = '文件资源';
        $this->icon = 'folder-open';
        $this->description = '按类型、日期、客户等维度分类存储与检索文件，提供版本管理与历史记录，基础权限控制保障敏感文件安全。';
    }
}
