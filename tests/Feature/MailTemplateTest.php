<?php

namespace Tests\Feature;

use App\Livewire\EmailDocument;
use App\Livewire\Settings;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Document;
use App\Models\MailSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.7.0：单据邮件模板——按类型措辞、落款规范（此致/敬礼/公司名/联系方式）、
 * 主题与正文摘要用产品名称（不含金额）、设置页按类型自定义模板并恢复默认。
 */
class MailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(array $attrs = []): CompanySetting
    {
        return CompanySetting::create(array_merge([
            'company_name' => '测试公司',
            'phone' => '13800000000',
            'email' => 'sales@test.com',
            'address' => '测试路 1 号',
        ], $attrs));
    }

    private function makeDoc(string $type, array $data = [], array $attrs = []): Document
    {
        $customer = Customer::create(['name' => '客户甲', 'email' => 'client@example.com']);

        return Document::create(array_merge([
            'type' => $type,
            'doc_no' => 'Q-001',
            'title' => '',
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-01',
            'data' => array_merge(['items' => [['name' => '镀液A'], ['name' => '镀液B']]], $data),
        ], $attrs));
    }

    public function test_发邮件页预填主题含产品名称与客户且落款规范不含金额(): void
    {
        $this->makeCompany();
        $doc = $this->makeDoc('quotation');

        $component = Livewire::test(EmailDocument::class, ['document' => $doc])
            ->assertSet('to', 'client@example.com')
            ->assertSet('subject', '【测试公司】报价单 Q-001 · 客户甲 · 镀液A、镀液B');

        $body = (string) $component->get('body');
        $this->assertStringContainsString('附件为报价单（单据号 Q-001），产品：镀液A、镀液B。', $body);
        $this->assertStringContainsString("此致\n敬礼！\n\n测试公司\n电话：13800000000\n邮箱：sales@test.com", $body);
        $this->assertStringNotContainsString('¥', $body);
        $this->assertStringNotContainsString('金额', $body);
        $this->assertStringNotContainsString('{', $body, '占位符应全部被替换');
        $this->assertStringNotContainsString("此致\n敬礼！\n\n客户甲", $body, '落款不应是客户名');
    }

    public function test_不同单据类型正文措辞不同且都不含金额(): void
    {
        $this->makeCompany();

        $expected = [
            'quotation' => '价格与交期',
            'delivery' => '签收',
            'contract' => '审阅合同条款',
            'statement' => '核对本期账目',
            'purchase' => '交期与数量',
        ];

        foreach ($expected as $type => $phrase) {
            $doc = $this->makeDoc($type, [], ['doc_no' => 'NO-' . $type]);
            $component = Livewire::test(EmailDocument::class, ['document' => $doc]);
            $subject = (string) $component->get('subject');
            $body = (string) $component->get('body');

            $this->assertStringContainsString($phrase, $body, $type . ' 应使用对应类型措辞');
            $this->assertStringNotContainsString('¥', $subject . $body, $type . ' 默认主题/正文不应含金额');
            $this->assertStringContainsString("此致\n敬礼！", $body, $type . ' 落款应为标准格式');
            $this->assertStringContainsString('测试公司', $body);
        }

        // 报价单主题带产品名称，对账单不拼产品
        $q = $this->makeDoc('quotation', [], ['doc_no' => 'Q-002']);
        $this->assertSame('【测试公司】报价单 Q-002 · 客户甲 · 镀液A、镀液B',
            Livewire::test(EmailDocument::class, ['document' => $q])->get('subject'));

        $s = $this->makeDoc('statement', [], ['doc_no' => 'YD-002']);
        $this->assertSame('【测试公司】对账单 YD-002 · 客户甲',
            Livewire::test(EmailDocument::class, ['document' => $s])->get('subject'));
    }

    public function test_无产品名称时主题不出现悬空分隔符且多余产品只显示前三项(): void
    {
        $this->makeCompany();

        $empty = $this->makeDoc('quotation', ['items' => []], ['doc_no' => 'Q-EMPTY']);
        $this->assertSame('【测试公司】报价单 Q-EMPTY · 客户甲',
            Livewire::test(EmailDocument::class, ['document' => $empty])->get('subject'));

        $many = $this->makeDoc('delivery', ['items' => [
            ['name' => 'A'], ['name' => 'B'], ['name' => 'C'], ['name' => 'D'], ['name' => 'A'],
        ]], ['doc_no' => 'S-MANY']);
        $this->assertSame('【测试公司】送货单 S-MANY · 客户甲 · A、B、C 等',
            Livewire::test(EmailDocument::class, ['document' => $many])->get('subject'));
    }

    public function test_联系方式为空时落款不出现空白的电话邮箱行(): void
    {
        $this->makeCompany(['phone' => '', 'email' => '']);
        $doc = $this->makeDoc('quotation');

        $body = (string) Livewire::test(EmailDocument::class, ['document' => $doc])->get('body');
        $this->assertStringNotContainsString('电话：', $body);
        $this->assertStringNotContainsString('邮箱：', $body);
        $this->assertStringContainsString("此致\n敬礼！\n\n测试公司\n" . now()->format('Y-m-d'), $body);
    }

    public function test_设置页按类型保存自定义模板后发邮件套用并可恢复默认(): void
    {
        $this->makeCompany();
        $doc = $this->makeDoc('quotation');

        Livewire::test(Settings::class)
            ->assertSet('template_type', 'quotation')
            ->set('template_subject', '自定义 {单据号} · {产品名称}')
            ->set('template_body', "你好 {客户名}：\n\n产品：{产品名称}\n单据日期：{单据日期}\n\n{公司名}")
            ->call('saveMailTemplate')
            ->assertHasNoErrors()
            ->assertSet('template_message', '模板已保存，之后发该类型单据邮件会自动套用。');

        $row = MailSetting::current();
        $this->assertSame('自定义 {单据号} · {产品名称}', $row->templates['quotation']['subject']);
        $this->assertFalse($row->templates['quotation']['body'] === '', '正文应保存');

        $component = Livewire::test(EmailDocument::class, ['document' => $doc]);
        $this->assertSame('自定义 Q-001 · 镀液A、镀液B', $component->get('subject'));
        $this->assertSame("你好 客户甲：\n\n产品：镀液A、镀液B\n单据日期：2026-08-01\n\n测试公司", (string) $component->get('body'));

        // 其它类型仍走默认模板
        $delivery = $this->makeDoc('delivery', [], ['doc_no' => 'S-001']);
        $this->assertStringContainsString('【测试公司】送货单 S-001', (string) Livewire::test(EmailDocument::class, ['document' => $delivery])->get('subject'));

        // 恢复默认
        Livewire::test(Settings::class)
            ->set('template_type', 'quotation')
            ->call('resetMailTemplate')
            ->assertSet('template_message', '已恢复为系统默认模板。');

        $this->assertArrayNotHasKey('quotation', MailSetting::current()->templates ?? []);
        $this->assertSame('【测试公司】报价单 Q-001 · 客户甲 · 镀液A、镀液B',
            Livewire::test(EmailDocument::class, ['document' => $doc])->get('subject'));
    }

    public function test_设置页切换单据类型载入对应模板且必填校验(): void
    {
        $this->makeCompany();

        $component = Livewire::test(Settings::class)
            ->assertSet('template_type', 'quotation')
            ->set('template_type', 'delivery');

        $this->assertStringContainsString('{产品名称}', (string) $component->get('template_subject'));
        $this->assertStringContainsString('签收', (string) $component->get('template_body'));

        Livewire::test(Settings::class)
            ->set('template_subject', '')
            ->set('template_body', '')
            ->call('saveMailTemplate')
            ->assertHasErrors(['template_subject', 'template_body']);
    }

    public function test_设置页展示邮件模板编辑区与占位符提示(): void
    {
        $this->makeCompany();

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('邮件正文模板')
            ->assertSee('{产品名称}')
            ->assertSee('恢复默认模板');
    }
}
