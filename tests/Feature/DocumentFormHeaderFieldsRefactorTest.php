<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 「页眉联系信息显示项」重构的回归测试。
 *
 * 背景：form.blade.php 里原本有一个 `@php $__hf = ... @endphp` 块用于算勾选默认值。
 * Blade 的 BladeCompiler::storePhpBlocks() 用非贪婪正则 /(?<!@)@php(.*?)@endphp/s 配对，
 * 只要文件里还留着这个块，日后任何人在它上方写一行行内 `@php(...)`，
 * 就会与该块的 `@endphp` 错配、静默吞掉中间几十行 —— 整页 Undefined variable 全崩。
 *
 * 重构把计算收敛到组件方法 DocumentForm::headerFields()，视图改为 @foreach 循环渲染。
 * 本测试锁死两件事：
 *   1. 编译陷阱确实消失（视图里不再有任何 php 指令，且页面能正常编译渲染）；
 *   2. 勾选逻辑与原版逐项等价（默认全选 / 自定义子集 / 空集合的兜底）。
 */
class DocumentFormHeaderFieldsRefactorTest extends TestCase
{
    use RefreshDatabase;

    /** 页眉联系信息的五个键与其中文标签（与视图里的映射保持一致）。 */
    private const HEADER_FIELDS = [
        'address' => '地址',
        'phone'   => '电话',
        'tax'     => '税号',
        'bank'    => '开户行',
        'account' => '账号',
    ];

    /**
     * 视图里不得再残留任何 php 指令（块级 `@php…@endphp` 或行内 `@php(...)`）。
     * 这是本次重构的核心约束：只要一个都不剩，storePhpBlocks 的错配陷阱就无从触发。
     */
    public function test_表单视图不再含任何php指令(): void
    {
        $path = resource_path('views/livewire/documents/form.blade.php');
        $this->assertFileExists($path);

        $source = file_get_contents($path);

        // 排除 Blade 注释 {{-- --}} 后再检查，避免注释里出现的说明文字造成误判。
        $code = preg_replace('/\{\{--.*?--\}\}/s', '', $source);

        $this->assertSame(
            0,
            preg_match_all('/(?<!@)@php\b/', $code),
            'form.blade.php 不得再含 @php 块或行内 @php(...)，否则 Blade 编译陷阱会复活'
        );
        $this->assertStringNotContainsString('@endphp', $code);
        // 旧实现遗留的临时变量也应一并消失
        $this->assertStringNotContainsString('$__hf', $code);
    }

    /**
     * 行为级验证：在文件最前面插入一行行内 php 指令后重新编译，页眉勾选区块必须原样幸存。
     *
     * 这是对「编译陷阱确实已死」的正面证明 —— 重构前，行内指令会与页眉处 php 块的结束标记
     * 非贪婪配对，把中间几十行（含整个打印设置区）吞成原始 PHP，下面的断言会全部落空。
     */
    public function test_文件顶部插入行内php指令后视图仍完整编译(): void
    {
        $source = file_get_contents(resource_path('views/livewire/documents/form.blade.php'));

        // 模拟「日后有人在上方加了一行行内 php 指令」这一真实诱因
        $probed = "@php(\$__probe = 1)\n" . $source;
        $compiled = \Illuminate\Support\Facades\Blade::compileString($probed);

        // 关键：被吞掉的内容不会凭空消失，而是被 storeRawBlock 收成「原始 PHP 段」后原样塞回，
        // 所以直接在编译结果里搜字符串是搜得到的、区分不出好坏。
        // 必须先剥掉所有 PHP 段，只看「真正会作为 HTML 输出」的部分。
        $htmlOnly = preg_replace('/<\?php.*?\?>/s', '', $compiled);

        // 这些标记都位于「诱因行」与原 php 块之间；重构前它们会整段沦为 PHP 代码（此断言必失败）
        foreach (['打印设置（纸张 / 页眉微调）', '纸张尺寸', '页眉联系信息显示项', '自定义页眉标语'] as $marker) {
            $this->assertStringContainsString(
                $marker,
                $htmlOnly,
                "「{$marker}」应作为 HTML 输出；若被吞成原始 PHP，说明 @php 编译陷阱已复活"
            );
        }
    }

    /**
     * 新建页能正常加载（HTTP 200，不抛 Blade 编译错误），
     * 且五个页眉字段默认全部处于 checked 状态。
     */
    public function test_新建页正常渲染且页眉字段默认全部勾选(): void
    {
        // v5.11.0：新建入口直接生成空白草稿并 302 到编辑页（跟随后即为带流程条的编辑页）
        $response = $this->followingRedirects()->get(route('documents.create', ['type' => 'quotation']));

        $response->assertOk();
        // 编译陷阱一旦触发，页面会以 Undefined variable 报错，这里正向确认关键区块渲染出来了
        $response->assertSee('页眉联系信息显示项');

        $html = $response->getContent();
        foreach (self::HEADER_FIELDS as $key => $label) {
            $this->assertStringContainsString(
                '<input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="' . $key . '" checked>',
                $html,
                "页眉字段 {$key}（{$label}）应默认勾选"
            );
        }
    }

    /**
     * 编辑页：已保存文档的自定义 header_fields 子集必须被如实还原，
     * 未选中的项不得渲染 checked。
     */
    public function test_编辑页按已保存的子集还原勾选态(): void
    {
        $doc = Document::create([
            'type'        => 'quotation',
            'doc_no'      => 'BJ-2026-0001',
            'title'       => '报价单 BJ-2026-0001',
            'issued_date' => '2026-08-03',
            'data'        => [
                'items' => [['name' => '镀镍添加剂', 'qty' => '1']],
                'print' => [
                    'header_fields' => ['address', 'phone'],
                ],
            ],
        ]);

        $response = $this->get(route('documents.edit', $doc->id));
        $response->assertOk();

        $html = $response->getContent();

        foreach (['address', 'phone'] as $checked) {
            $this->assertStringContainsString(
                'value="' . $checked . '" checked>',
                $html,
                "已保存的页眉字段 {$checked} 应保持勾选"
            );
        }

        foreach (['tax', 'bank', 'account'] as $unchecked) {
            $this->assertStringNotContainsString(
                'value="' . $unchecked . '" checked>',
                $html,
                "未保存的页眉字段 {$unchecked} 不应勾选"
            );
            // 未勾选项本身仍要渲染出来（只是不带 checked）。
            // @checked(false) 什么都不输出，故属性与 '>' 之间保留一个空格 —— 与重构前逐字节一致。
            $this->assertStringContainsString('value="' . $unchecked . '" >', $html);
        }
    }

    /**
     * 组件侧：headerFields() 的返回值语义与旧视图里的 `?? [...]` 完全一致。
     */
    public function test_组件方法返回默认值与已保存值(): void
    {
        // 新建：mount 里的 initPrintSettings 已铺好默认全选
        $component = Livewire::test(DocumentForm::class, ['type' => 'quotation']);
        $component->assertOk();
        $this->assertSame(
            ['address', 'phone', 'tax', 'bank', 'account'],
            $component->instance()->headerFields()
        );

        // printSettings 被清空的极端场景，`??` 兜底仍给出完整默认值
        $component->set('printSettings', []);
        $this->assertSame(
            ['address', 'phone', 'tax', 'bank', 'account'],
            $component->instance()->headerFields()
        );

        // 自定义子集：原样返回，不做补齐
        $component->set('printSettings', ['header_fields' => ['tax']]);
        $this->assertSame(['tax'], $component->instance()->headerFields());
    }

    /**
     * 各「已启用」文件类型的新建页都要能打开：form.blade.php 是所有类型共用的外壳，
     * 编译陷阱一旦复活会波及全部类型，这里做一次横向覆盖。
     * （只覆盖 enabled=true 的类型：禁用类型如 return 已被路由 404 拦截，
     * 见 RobustnessEdgeCaseTest::test_E2b_禁用类型新建页404。）
     */
    public function test_所有文件类型的新建页均可正常打开(): void
    {
        $types = array_keys(array_filter(
            config('document_types.types', []),
            static fn (array $t): bool => (bool) ($t['enabled'] ?? false)
        ));
        $this->assertNotEmpty($types, '类型注册表不应为空');

        foreach ($types as $type) {
            // v5.11.0：新建入口 302 到编辑页（跟随后编辑页 200 并渲染页眉设置）
            $this->followingRedirects()
                ->get(route('documents.create', ['type' => $type]))
                ->assertOk()
                ->assertSee('页眉联系信息显示项');
        }
    }
}
