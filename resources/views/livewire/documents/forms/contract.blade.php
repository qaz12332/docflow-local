{{-- 条款 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">币种</label>
            <input class="field-input" wire:model="data.currency" value="{{ $data['currency'] ?? '' }}" placeholder="¥">
        </div>
        <div>
            <label class="field-label">交货期</label>
            <textarea class="field-input" rows="2" wire:model="data.delivery_term" placeholder="例如：收到预付款后 7-15 个工作日内发货">{{ $data['delivery_term'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">付款方式</label>
            <div class="flex flex-wrap gap-2 mb-2">
                @php
                    $paymentOptions = [
                        'prepay_50'   => '预付 50%',
                        'prepay_100'  => '预付 100%（全款）',
                        'monthly_30'  => '月结 30 天',
                        'custom'      => '自定义',
                    ];
                @endphp
                @foreach ($paymentOptions as $val => $label)
                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition
                        {{ ($data['payment'] ?? '') == $val
                            ? 'border-brand-500 bg-brand-50 text-brand-700 dark:bg-brand-900/30 dark:text-brand-300'
                            : 'border-slate-200 text-slate-600 hover:border-slate-300 dark:border-slate-600 dark:text-slate-400' }}">
                        <input type="radio" wire:model="data.payment" value="{{ $val }}"
                               class="sr-only">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            @if(($data['payment'] ?? '') == 'custom')
            <textarea class="field-input" rows="2" wire:model="data.payment_custom" placeholder="输入自定义付款方式...">{{ $data['payment_custom'] ?? '' }}</textarea>
            @endif
        </div>
        <div>
            <label class="field-label">法律条款（质量保证 / 违约责任 / 争议解决 / 其他约定）<span class="font-normal text-slate-400">（已预设标准模板，可按需修改）</span></label>
            <textarea class="field-input" rows="14" wire:model="data.legal_clauses">{{ $data['legal_clauses'] ?? '' }}</textarea>
        </div>
    </div>
</section>