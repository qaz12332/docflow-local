<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">用户管理</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">账号列表 · 停用/启用 · 重置密码</p>
        </div>
        <a href="{{ route('users.create') }}"
           class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
            + 新增用户
        </a>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    @error('toggle')
        <div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:bg-rose-900/30 dark:text-rose-300">
            {{ $message }}
        </div>
    @enderror

    {{-- 筛选 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <input type="text" wire:model.live="search" placeholder="搜索姓名 / 邮箱"
               class="field-input w-72" wire:loading.class="opacity-60">
        <select wire:model.live="filterStatus" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部状态</option>
            <option value="active" @selected($filterStatus === 'active')>启用</option>
            <option value="inactive" @selected($filterStatus === 'inactive')>停用</option>
        </select>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">账号</th>
                        <th class="px-4 py-3">角色</th>
                        <th class="px-4 py-3">创建时间</th>
                        <th class="px-4 py-3">最后登录</th>
                        <th class="px-4 py-3">状态</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($users as $u)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-4 py-3">
                                <div class="long-name-cell font-medium text-slate-800 dark:text-slate-100" title="{{ $u->name }}">{{ $u->name }}</div>
                                <div class="text-xs text-slate-400 dark:text-slate-500">{{ $u->email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if ($u->is_admin)
                                    <span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">管理员</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-300">成员</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $u->created_at?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $u->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($u->is_active)
                                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">启用</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:bg-rose-500/10 dark:text-rose-400">停用</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('users.edit', $u->id) }}" class="text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                                    @if ($u->id !== auth()->id())
                                        <button wire:click="toggleActive({{ $u->id }})"
                                                wire:confirm="确定{{ $u->is_active ? '停用' : '启用' }}该用户？"
                                                class="{{ $u->is_active ? 'text-rose-500 hover:text-rose-600' : 'text-emerald-600 hover:text-emerald-700' }}">
                                            {{ $u->is_active ? '停用' : '启用' }}
                                        </button>
                                    @else
                                        <span class="text-slate-300 dark:text-slate-600">当前账号</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-empty-state icon="users">
                                    还没有用户。点击右上角「新增用户」创建第一个同事账号。
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">
            {{ $users->links() }}
        </div>
    </div>
</div>
