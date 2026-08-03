<?php

namespace App\Livewire\Auth;

use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class PasswordChange extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** 是否强制改密（首登场景 U-02 / U-08）。 */
    public bool $forced = false;

    public function mount(): void
    {
        $this->forced = (bool) (Auth::user()?->must_change_password ?? false);
    }

    /**
     * 修改密码（强制改密 + 自助改密，同一组件双场景）。
     *
     * S7：新密码哈希由 User::casts() 的 'password' => 'hashed' 自动完成，
     * 业务代码禁止手动 Hash::make()。唯一例外是校验旧密码用 Hash::check()。
     * 注意：返回类型不加注解 —— Livewire 的 redirect() 返回自身 Redirector。
     */
    public function submit()
    {
        $user = Auth::user();

        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'password_confirmation' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            $this->addError('current_password', '当前密码不正确');

            return null;
        }

        $user->update([
            'password' => $validated['password'],
            'must_change_password' => false,
        ]);

        ActivityLogger::log(ActivityLog::ACTION_PASSWORD_CHANGED, 'user', $user->id, $user->name);

        session()->flash('notify', '密码修改成功');

        return redirect()->route('dashboard');
    }

    public function render(): View
    {
        return view('livewire.auth.password-change');
    }
}
