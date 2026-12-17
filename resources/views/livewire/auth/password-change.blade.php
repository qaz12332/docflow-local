<div class="glass rounded-2xl p-6 shadow-xl sm:p-8">
    <div class="mb-8 text-center">
        <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 shadow-lg shadow-brand-600/30">
            <span class="text-2xl font-black text-white">U</span>
        </div>
        <h1 class="text-xl font-bold text-slate-900 dark:text-white">修改密码</h1>
        @if ($forced)
            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm font-medium text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">
                首次登录须先修改初始密码，完成后才能进入系统
            </p>
        @else
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">请设置新的登录密码</p>
        @endif
    </div>

    @if (session('notify'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
            {{ session('notify') }}
        </p>
    @endif

    <form wire:submit="submit" class="space-y-4">
        <div>
            <label for="current_password" class="field-label">当前密码</label>
            <input id="current_password" type="password" class="field-input text-base min-h-11" wire:model="current_password"
                   autocomplete="current-password" required>
            @error('current_password') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password" class="field-label">新密码</label>
            <input id="password" type="password" class="field-input text-base min-h-11" wire:model.blur="password"
                   autocomplete="new-password" required>
            @error('password') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            <p class="field-help">至少 8 位，且必须同时包含字母和数字</p>
        </div>

        <div>
            <label for="password_confirmation" class="field-label">确认新密码</label>
            <input id="password_confirmation" type="password" class="field-input text-base min-h-11" wire:model="password_confirmation"
                   autocomplete="new-password" required>
            @error('password_confirmation') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>

        <button type="submit"
                class="w-full min-h-11 rounded-lg bg-brand-600 px-4 py-2.5 text-base font-semibold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500/50">
            保存新密码
        </button>
    </form>
</div>
