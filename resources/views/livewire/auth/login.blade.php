<div class="glass rounded-2xl p-6 shadow-xl sm:p-8">
    <div class="mb-8 text-center">
        <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 shadow-lg shadow-brand-600/30">
            <span class="text-2xl font-black text-white">D</span>
        </div>
        <h1 class="text-xl font-bold text-slate-900 dark:text-white">{{ \App\Support\CompanyBrand::appName() }}</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">请登录后继续使用</p>
    </div>

    <form wire:submit="submit" class="space-y-4">
        <div>
            <label for="email" class="field-label">邮箱</label>
            <input id="email" type="email" class="field-input text-base min-h-11" wire:model="email" value="{{ $email }}"
                   placeholder="name@example.com" autocomplete="username" required>
            @error('email') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password" class="field-label">密码</label>
            <input id="password" type="password" class="field-input text-base min-h-11" wire:model="password"
                   autocomplete="current-password" required>
            @error('password') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400">
                <input type="checkbox" wire:model="remember" @checked($remember)
                       class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-800">
                记住登录
            </label>
        </div>

        <button type="submit"
                class="w-full min-h-11 rounded-lg bg-brand-600 px-4 py-2.5 text-base font-semibold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500/50">
            登录
        </button>
    </form>
</div>
