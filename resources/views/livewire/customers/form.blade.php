<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('customers.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 客户管理</a>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $customerId ? '编辑客户' : '新增客户' }}</h2>
        </div>
    </div>

    <form wire:submit.prevent="save" class="space-y-6 pb-24 md:pb-0">

        {{-- ── 第一段：基本信息 ── --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">基本信息</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label">客户编号</label>
                    <input class="field-input" wire:model="code" value="{{ $code }}" placeholder="如 CUS-001">
                    <p class="field-help">新增时自动生成（CUS-xxx），可手动修改，留空则由系统生成。</p>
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
                    <select class="field-input max-w-full truncate" wire:model="level">
                        <option value="" {{ $level == '' ? 'selected' : '' }}>未分级</option>
                        @foreach ($levels as $lv)
                            <option value="{{ $lv }}" {{ $level == $lv ? 'selected' : '' }}>{{ $lv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">营业执照地址（注册地址）</label>
                    <input class="field-input" wire:model="address" value="{{ $address }}" placeholder="营业执照上的地址">
                </div>
            </div>
        </section>

        {{-- ── 第二段：开票资料（从开票收款资料提取） ── --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">开票资料 <span class="font-normal text-slate-400">（用于对账单 / 开票 / 合同）</span></h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">统一社会信用代码 / 税号</label>
                    <input class="field-input" wire:model="tax_number" value="{{ $tax_number }}" placeholder="如 91441900MAxxxxxxx">
                </div>
                <div>
                    <label class="field-label">开户行</label>
                    <input class="field-input" wire:model="bank_name" value="{{ $bank_name }}" placeholder="如 中国银行东莞xx支行">
                </div>
                <div class="sm:col-span-2">
                    <label class="field-label">银行账号</label>
                    <input class="field-input" wire:model="bank_account" value="{{ $bank_account }}" placeholder="银行账号">
                </div>
            </div>
        </section>

        {{-- ── 第三段：收货信息 ── --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">收货信息 <span class="font-normal text-slate-400">（实际送货地址，可能与注册地址不同）</span></h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="field-label">收货地址</label>
                    <input class="field-input" wire:model="shipping_address" value="{{ $shipping_address }}" placeholder="实际收货地址（留空则默认使用注册地址）">
                </div>
            </div>
        </section>

        {{-- 备注 --}}
        <section>
            <label class="field-label">备注</label>
            <textarea rows="3" class="field-input" wire:model="remark">{{ $remark }}</textarea>
        </section>

        {{-- ── 证件文件上传 ── --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">
                证件文件
                <span class="font-normal text-slate-400">（营业执照、开票资料等，保存后可在「文件资源」中查看）</span>
            </h3>

            @if($existingFiles->count() > 0)
            <div class="mb-4 space-y-2">
                @foreach($existingFiles as $file)
                <div class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-4 py-2.5 dark:border-slate-700 dark:bg-slate-900/50">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="inline-flex shrink-0 items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
                            {{ $file->typeLabel() }}
                        </span>
                        <span class="truncate text-sm text-slate-700 dark:text-slate-200" title="{{ $file->file_name }}">{{ $file->file_name }}</span>
                        <span class="shrink-0 text-xs text-slate-400">{{ round($file->file_size / 1024, 1) }} KB</span>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <a href="{{ $file->url() }}" target="_blank" class="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">查看</a>
                        <button type="button" wire:click="deleteCustomerFile({{ $file->id }})" wire:confirm="确定删除「{{ $file->file_name }}」？"
                                class="text-sm text-rose-400 hover:text-rose-600">删除</button>
                    </div>
                </div>
                @endforeach
            </div>
            @endif

            {{-- 上传表单 --}}
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex-1 min-w-[200px]">
                    <label class="field-label">选择文件</label>
                    <input type="file" wire:model="uploadFile"
                           accept=".pdf,.png,.jpg,.jpeg,.gif,.bmp,.doc,.docx"
                           class="field-input text-base file:mr-4 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                    @error('uploadFile')<p class="field-help text-rose-500">{{ $message }}@enderror
                </div>
                <div>
                    <label class="field-label">文件类型</label>
                    <select class="field-input w-auto max-w-full truncate py-1.5" wire:model="uploadFileType">
                        @foreach ($fileTypeOptions as $val => $label)
                            <option value="{{ $val }}" {{ $uploadFileType == $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" wire:click="uploadCustomerFile"
                        class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-50"
                        {{ !$uploadFile ? 'disabled' : '' }}>
                    上传
                </button>
            </div>
            @if(session('notify_file'))
            <p class="mt-2 text-sm text-green-600 dark:text-green-400">{{ session('notify_file') }}</p>
            @endif
        </section>

        <div class="mobile-action-bar fixed bottom-0 inset-x-0 z-40 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur md:static md:bg-transparent md:px-0 md:pb-0 md:pt-5 md:shadow-none md:backdrop-blur-none dark:border-slate-700 dark:bg-slate-900/95 md:dark:bg-transparent">
            <button type="submit" class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                保存
            </button>
            <a href="{{ route('customers.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                取消
            </a>
        </div>
    </form>
</div>
