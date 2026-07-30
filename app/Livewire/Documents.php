<?php

namespace App\Livewire;

use App\Models\Document;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.app')]
class Documents extends Component
{
    public string $filterType = '';

    /**
     * 已开放新建的文件类型（用于顶部入口卡片）。
     */
    public function enabledTypes(): Collection
    {
        return collect(config('document_types.types', []))
            ->filter(fn ($t) => ($t['enabled'] ?? false))
            ->map(fn ($t, $key) => ['key' => $key, ...$t]);
    }

    public function delete(int $id): void
    {
        Document::findOrFail($id)->delete();
        session()->flash('notify', '文件已删除');
    }

    public function render(): View
    {
        $query = Document::query()->orderByDesc('created_at');
        if ($this->filterType) {
            $query->where('type', $this->filterType);
        }

        return view('livewire.documents.index', [
            'enabledTypes' => $this->enabledTypes(),
            'documents'    => $query->get(),
            'allTypes'     => config('document_types.types', []),
        ]);
    }
}
