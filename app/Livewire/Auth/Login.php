<?php

namespace App\Livewire\Auth;

use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    /** 记住登录：默认勾选。 */
    public bool $remember = true;

    /**
     * 登录（U-01）。
     *
     * 关键点：把 is_active=true 直接塞进 attempt 凭据，停用账号在认证层就被拒。
     * 注意：返回类型不加注解 —— Livewire 的 redirect() 返回自身 Redirector，
     * 与 Illuminate\Http\RedirectResponse 并非同一类型。
     */
    public function submit()
    {
        $validated = $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('email', '尝试次数过多，请稍后再试。');

            return null;
        }

        if (! Auth::attempt([
            'email' => $validated['email'],
            'password' => $validated['password'],
            'is_active' => true,
        ], $this->remember)) {
            RateLimiter::hit($throttleKey, 60);
            ActivityLogger::log(
                ActivityLog::ACTION_LOGIN_FAILED,
                'user',
                null,
                $validated['email'],
                '登录失败：邮箱或密码不正确'
            );
            $this->addError('email', '邮箱或密码不正确，或账号已被停用');

            return null;
        }

        RateLimiter::clear($throttleKey);

        $user = Auth::user();
        session()->regenerate(); // 防会话固定攻击

        $user?->forceFill(['last_login_at' => now()])->saveQuietly();

        ActivityLogger::log(ActivityLog::ACTION_LOGIN, 'user', $user?->id, $user?->name);

        if ($user?->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * 登录限流键：按 IP + 邮箱维度（防爆破）。
     */
    private function throttleKey(): string
    {
        return 'login:'.request()->ip().':'.$this->email;
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }
}
