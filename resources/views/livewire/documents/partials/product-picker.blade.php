@php
    // 原生 select 替代原先的 Alpine 搜索拾取器。
    // 原实现用 x-data='{ options: @js(...) }'，@js 渲染出 JSON.parse('...') 的单引号，
    // 与外层 x-data 的单引号属性冲突，导致整页 Alpine 初始化失败、所有 Livewire wire:model 失效
    // （客户自动带出、付款方式反馈、产品选择都挂掉）。这里改用与原 statement 明细同款的
    // 原生 <select> + wire:change 调用 applyProduct，稳定可靠。
@endphp
<select class="field-input w-full max-w-full truncate text-base" wire:model="data.items.{{ $i }}.product_id" wire:change="applyProduct({{ $i }}, $event.target.value)">
    <option value="">— 手填 —</option>
    @foreach ($productOptions as $po)
        <option value="{{ $po->id }}" @selected(($it['product_id'] ?? '') == $po->id)>{{ $po->name }}@if($po->code)（{{ $po->code }}）@endif</option>
    @endforeach
</select>
