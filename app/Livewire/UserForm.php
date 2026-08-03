<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

#[Layout('layouts.app')]
class UserForm extends Component
{
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    /** 初始密码（新增必填；编辑留空表示不改，S7：由 hashed cast 自动加密）。 */
    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_admin = false;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        if ($id) {
            $u = User::findOrFail($id);
            $this->userId = $u->id;
            $this->name = $u->name;
            $this->email = $u->email;
            $this->is_admin = $u->is_admin;
            $this->is_active = $u->is_active;
        }
    }

    /**
     * 新增 / 编辑用户（U-03）。
     * 编辑时密码字段留空表示不修改密码。
     */
    public function save(): Redirector
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->userId)],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            'password_confirmation' => ['nullable', 'string'],
            'is_admin' => ['boolean'],
            'is_active' => ['boolean'],
        ];

        if (! $this->userId) {
            $rules['password'][0] = 'required'; // 新增必须设初始密码（不做邮件邀请，见设计 Q4）
        }

        $validated = $this->validate($rules);

        $attrs = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_admin' => (bool) $validated['is_admin'],
            'is_active' => (bool) $validated['is_active'],
        ];

        if (! empty($validated['password'])) {
            $attrs['password'] = $validated['password'];
        }

        if ($this->userId) {
            $user = User::findOrFail($this->userId);
            $user->update($attrs);
            ActivityLogger::log(ActivityLog::ACTION_USER_UPDATED, 'user', $user->id, $user->name);
            session()->flash('notify', '已更新用户：' . $user->name);
        } else {
            // 初始密码是管理员口头告知的，首登必须强制改密（与 bootstrap 初始管理员一致）
            $user = User::create($attrs + ['must_change_password' => true]);
            ActivityLogger::log(ActivityLog::ACTION_USER_CREATED, 'user', $user->id, $user->name);
            session()->flash('notify', '已新增用户：' . $user->name);
        }

        return redirect()->route('users.index');
    }

    public function render(): View
    {
        return view('livewire.users.form');
    }
}
