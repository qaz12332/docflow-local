<?php

namespace Tests\Feature;

use App\Livewire\EmailDocument;
use App\Livewire\Settings;
use App\Models\Customer;
use App\Models\Document;
use App\Models\MailSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.6.0：系统设置里的发件邮箱（SMTP）配置——保存/加密、授权码留空不覆盖、
 * 运行期注入 mail 配置、测试发送、未配置时单据邮件不误报已发送。
 */
class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_设置页保存SMTP配置并加密存储密码且运行期立即生效(): void
    {
        $this->get(route('settings.index'))->assertOk()->assertSee('邮件设置');

        Livewire::test(Settings::class)
            ->set('mail_host', 'smtp.qq.com')
            ->set('mail_port', '465')
            ->set('mail_encryption', 'ssl')
            ->set('mail_username', 'boss@qq.com')
            ->set('mail_password', 'auth-code-123')
            ->set('mail_from_address', 'boss@qq.com')
            ->set('mail_from_name', '测试公司')
            ->call('saveMailSettings')
            ->assertHasNoErrors()
            ->assertSet('mail_password', '')
            ->assertSet('mail_configured', true);

        $row = MailSetting::current();
        $this->assertSame('smtp.qq.com', $row->host);
        $this->assertSame(465, $row->port);
        $this->assertSame('ssl', $row->encryption);
        $this->assertSame('auth-code-123', $row->password, '模型读取时应自动解密');

        $raw = (string) DB::table('mail_settings')->where('id', 1)->value('password');
        $this->assertNotSame('auth-code-123', $raw, '授权码/密码必须加密入库');
        $this->assertStringNotContainsString('auth-code-123', $raw);

        // 运行期配置已切换到 SMTP
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.qq.com', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('boss@qq.com', config('mail.mailers.smtp.username'));
        $this->assertSame('auth-code-123', config('mail.mailers.smtp.password'));
        $this->assertSame('boss@qq.com', config('mail.from.address'));
        $this->assertSame('测试公司', config('mail.from.name'));
    }

    public function test_密码留空保存不覆盖已存授权码_换服务器或账号可替换(): void
    {
        MailSetting::create([
            'id' => 1,
            'host' => 'smtp.qq.com',
            'port' => 465,
            'encryption' => 'ssl',
            'username' => 'old@qq.com',
            'password' => 'old-auth-code',
            'from_address' => 'old@qq.com',
        ]);

        // 只换服务器/账号，密码留空 → 沿用旧授权码
        Livewire::test(Settings::class)
            ->set('mail_host', 'smtp.163.com')
            ->set('mail_username', 'new@163.com')
            ->set('mail_from_address', 'new@163.com')
            ->set('mail_password', '')
            ->call('saveMailSettings')
            ->assertHasNoErrors();

        $row = MailSetting::current();
        $this->assertSame('smtp.163.com', $row->host);
        $this->assertSame('new@163.com', $row->username);
        $this->assertSame('old-auth-code', $row->password, '留空不应覆盖已存授权码');

        // 填新授权码 → 替换
        Livewire::test(Settings::class)
            ->set('mail_password', 'new-auth-code')
            ->call('saveMailSettings')
            ->assertHasNoErrors();
        $this->assertSame('new-auth-code', MailSetting::current()->password);
    }

    public function test_测试发送使用当前表单配置且校验收件人(): void
    {
        Mail::fake();

        Livewire::test(Settings::class)
            ->set('mail_host', 'smtp.qq.com')
            ->set('mail_port', '465')
            ->set('mail_encryption', 'ssl')
            ->set('mail_username', 'boss@qq.com')
            ->set('mail_password', 'auth')
            ->set('mail_from_address', 'boss@qq.com')
            ->set('mail_test_to', 'dest@example.com')
            ->call('sendTestMail')
            ->assertHasNoErrors()
            ->assertSet('mail_test_ok', true)
            ->assertSee('测试邮件已发送至 dest@example.com');

        $this->assertSame('smtp.qq.com', config('mail.mailers.smtp.host'));

        Livewire::test(Settings::class)
            ->set('mail_host', 'smtp.qq.com')
            ->set('mail_port', '465')
            ->set('mail_test_to', 'not-an-email')
            ->call('sendTestMail')
            ->assertHasErrors('mail_test_to');
    }

    public function test_保存邮件设置必填校验(): void
    {
        Livewire::test(Settings::class)
            ->set('mail_host', '')
            ->set('mail_port', '0')
            ->set('mail_from_address', 'bad-email')
            ->call('saveMailSettings')
            ->assertHasErrors(['mail_host', 'mail_port', 'mail_from_address']);

        $this->assertSame(0, MailSetting::count());
    }

    public function test_未配置发件邮箱时单据邮件不误报已发送(): void
    {
        config(['mail.default' => 'log']);

        $customer = Customer::create(['name' => '邮件客户', 'email' => 'client@example.com']);
        $doc = Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-MAIL-001',
            'title' => '报价单',
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-01',
            'data' => ['customer_name' => '邮件客户', 'items' => []],
        ]);

        Livewire::test(EmailDocument::class, ['document' => $doc])
            ->set('to', 'client@example.com')
            ->call('send')
            ->assertSet('sent', false)
            ->assertSet('statusMessage', '尚未配置发件邮箱：请先到「系统设置 → 邮件设置」填写 SMTP 后再发送。');
    }
}
