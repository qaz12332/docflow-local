<?php

namespace App\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
abstract class ModulePlaceholder extends Component
{
    public string $title = '';
    public string $icon = 'puzzle-piece';
    public string $description = '该模块将在后续开发阶段实现。';

    public function render()
    {
        return view('livewire.coming-soon');
    }
}
