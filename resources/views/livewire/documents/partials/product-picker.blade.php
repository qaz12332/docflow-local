@php $pid = (int) ($it['product_id'] ?? 0); @endphp
<div x-data='{
        options: @js($productOptions),
        index: {{ $i }},
        pid: {{ $pid }},
        q: "",
        open: false,
        selectedName() {
            const f = this.options.find(o => o.id === this.pid);
            return f ? f.name : "";
        },
        filtered() {
            const q = (this.q || "").trim();
            if (!q) return this.options.slice(0, 25);
            return this.options.filter(o =>
                (o.name && o.name.indexOf(q) !== -1) ||
                (o.code && o.code.indexOf(q) !== -1)
            ).slice(0, 25);
        },
        choose(o) {
            this.pid = o.id;
            this.q = "";
            this.open = false;
            $wire.set("data.items." + this.index + ".product_id", o.id);
            $wire.call("applyProduct", this.index, o.id);
        }
    }'
    class="relative" @click.outside="open = false">
    <input type="text"
           class="field-input w-full text-xs"
           autocomplete="off"
           placeholder="搜索产品名/编码…"
           :value="open ? q : selectedName()"
           @focus="open = true"
           @input="q = $event.target.value; open = true"
           @keydown.escape="open = false">
    <template x-if="open">
        <ul class="absolute z-30 mt-1 max-h-52 w-full overflow-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
            <template x-for="o in filtered()" :key="o.id">
                <li @click="choose(o)"
                    class="cursor-pointer px-3 py-1.5 text-xs text-slate-700 hover:bg-brand-50 dark:text-slate-200 dark:hover:bg-brand-900/30"
                    x-text="o.name + (o.code ? '（' + o.code + '）' : '') + (o.spec ? ' · ' + o.spec : '')"></li>
            </template>
            <li x-show="filtered().length === 0" class="px-3 py-2 text-xs text-slate-400">无匹配产品</li>
        </ul>
    </template>
</div>
