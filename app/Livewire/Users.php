<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Users extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    /**
     * 仅管理员可进用户管理（页面 + 表单双保险，路由层也靠 mount 兜底）。
     */
    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);
    }

    /**
     * 停用 / 启用账号（U-07）。
     * 禁止停用自己，否则管理员能把自己锁死。
     */
    public function toggleActive(int $id): void
    {
        if ($id === auth()->id()) {
            $this->addError('toggle', '不能停用自己');

            return;
        }

        $user = User::findOrFail($id);
        $user->is_active = ! $user->is_active;
        $user->save();

        ActivityLogger::log(
            $user->is_active ? ActivityLog::ACTION_USER_ENABLED : ActivityLog::ACTION_USER_DISABLED,
            'user',
            $user->id,
            $user->name
        );

        session()->flash('notify', ($user->is_active ? '已启用' : '已停用') . '用户：' . $user->name);
    }

    public function render(): View
    {
        $query = User::query();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%");
            });
        }

        if ($this->filterStatus !== '') {
            $query->where('is_active', $this->filterStatus === 'active');
        }

        $users = $query->orderByDesc('id')->paginate(15);

        return view('livewire.users.index', compact('users'));
    }
}
