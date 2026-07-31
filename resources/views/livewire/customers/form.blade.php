<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('customers.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 客户管理</a>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $customerId ? '编辑客户' : '新增客户' }}</h2>
        </div>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">基本信息</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label">客户编号</label>
                    <input class="field-input" wire:model="code" value="{{ $code }}" placeholder="如 CUS-001">
                </div>
                <div>
                    <label class="field-label">客户名称 <span class="text-rose-500">*</span></label>
                    <input class="field-input" wire:model="name" value="{{ $name }}">
                    @error('name')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label">联系人</label>
                    <input class="field-input" wire:model="contact_name" value="{{ $contact_name }}">
                </div>
                <div>
                    <label class="field-label">电话</label>
                    <input class="field-input" wire:model="phone" value="{{ $phone }}">
                </div>
                <div>
                    <label class="field-label">邮箱</label>
                    <input class="field-input" wire:model="email" type="email" value="{{ $email }}">
                    @error('email')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label">信用额度</label>
                    <input class="field-input" wire:model="credit_limit" value="{{ $credit_limit }}" placeholder="0.00" inputmode="decimal">
                </div>
                <div>
                    <label class="field-label">分类</label>
                    <input class="field-input" wire:model="category" value="{{ $category }}" placeholder="如 电子 / 汽车 / 珠宝">
                </div>
                <div>
                    <label class="field-label">分级</label>
                    <select class="field-input" wire:model="level">
                        <option value="" {{ $level == '' ? 'selected' : '' }}>未分级</option>
                        @foreach ($levels as $lv)
                            <option value="{{ $lv }}" {{ $level == $lv ? 'selected' : '' }}>{{ $lv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">地址</label>
                    <input class="field-input" wire:model="address" value="{{ $address }}">
                </div>
            </div>
        </section>

        <section>
            <label class="field-label">备注</label>
            <textarea rows="3" class="field-input" wire:model="remark">{{ $remark }}</textarea>
        </section>

        <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5 dark:border-slate-700">
            <button type="submit" class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                保存
            </button>
            <a href="{{ route('customers.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                取消
            </a>
        </div>
    </form>
</div>
