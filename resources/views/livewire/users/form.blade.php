<div>
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $userId ? '编辑用户' : '新增用户' }}</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
            {{ $userId ? '修改账号信息；密码留空表示不修改' : '创建同事账号，并当场设置初始密码（不做邮件邀请）' }}
        </p>
    </div>

    <div class="max-w-xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <form wire:submit="save" class="space-y-4">
            <div>
                <label for="name" class="field-label">姓名</label>
                <input id="name" type="text" class="field-input" wire:model="name" value="{{ $name }}"
                       placeholder="同事姓名" required>
                @error('name') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="email" class="field-label">邮箱（登录账号）</label>
                <input id="email" type="email" class="field-input" wire:model="email" value="{{ $email }}"
                       placeholder="name@example.com" autocomplete="off" required>
                @error('email') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="field-label">{{ $userId ? '重置密码（留空不改）' : '初始密码' }}</label>
                <input id="password" type="password" class="field-input" wire:model.blur="password"
                       autocomplete="new-password" {{ $userId ? '' : 'required' }}>
                @error('password') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                <p class="field-help">至少 8 位，且必须同时包含字母和数字</p>
            </div>

            <div>
                <label for="password_confirmation" class="field-label">确认密码</label>
                <input id="password_confirmation" type="password" class="field-input" wire:model="password_confirmation"
                       autocomplete="new-password" {{ $userId ? '' : 'required' }}>
                @error('password_confirmation') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-wrap gap-6 pt-1">
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" wire:model="is_admin" value="1" @checked($is_admin)
                           class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-800">
                    管理员（可管理账号 / 查看操作日志）
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" wire:model="is_active" value="1" @checked($is_active)
                           class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-800">
                    启用（停用后无法登录）
                </label>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit"
                        class="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500/50">
                    保存
                </button>
                <a href="{{ route('users.index') }}" class="text-sm text-slate-500 hover:text-slate-700 dark:text-slate-400">返回列表</a>
            </div>
        </form>
    </div>
</div>
