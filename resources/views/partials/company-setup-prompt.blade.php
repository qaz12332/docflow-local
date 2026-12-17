{{--
    v5.0.0 首次登录引导。
    判定标准：company_settings id=1 的 company_name 为空 → 新客户；已填公司名的现场客户完全不渲染本片段。
    关闭行为：sessionStorage 记录标记，仅本次浏览器会话不再提示；下次会话未填仍提示，直到填了公司名。
    不影响登录认证、路由与任何业务逻辑。
--}}
@php
    $__showCompanySetupPrompt = ! \App\Support\CompanyBrand::hasCompanyName();
    $__setupDismissKey = \App\Support\CompanyBrand::SETUP_DISMISS_KEY;
@endphp

@if ($__showCompanySetupPrompt)
    <div id="company-setup-prompt"
         data-test="company-setup-prompt"
         x-data="{
             open: true,
             init() {
                 try {
                     if (sessionStorage.getItem(@js($__setupDismissKey)) === '1') this.open = false;
                 } catch (e) {
                     // 隐私模式下 sessionStorage 不可用：保持提示，不影响功能
                 }
             },
             dismiss() {
                 this.open = false;
                 try {
                     sessionStorage.setItem(@js($__setupDismissKey), '1');
                 } catch (e) {
                     // 同上，静默降级
                 }
             }
         }">
        <template x-if="open">
            <div class="fixed inset-0 z-[120] flex items-end justify-center p-4 sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="company-setup-title">
                <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-sm" @click="dismiss()"></div>
                <div class="relative w-full max-w-md rounded-2xl bg-white p-6 pt-[calc(1.5rem+env(safe-area-inset-top))] pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:bg-slate-900">
                    <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-600 text-lg font-black text-white">D</div>
                    <h2 id="company-setup-title" class="text-lg font-bold text-slate-900 dark:text-white">完善公司信息</h2>
                    <p class="mt-2 text-base leading-relaxed text-slate-600 dark:text-slate-300">
                        欢迎使用本系统，请先到系统设置填写公司名称并上传 LOGO，商务文件将自动使用这些信息。
                    </p>
                    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="dismiss()"
                                class="min-h-11 rounded-lg border border-slate-300 px-4 py-2.5 text-base font-medium text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                            稍后再说
                        </button>
                        <a href="{{ route('settings.index') }}" @click="dismiss()"
                           class="inline-flex min-h-11 items-center justify-center rounded-lg bg-brand-600 px-4 py-2.5 text-base font-semibold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700">
                            去系统设置
                        </a>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endif
