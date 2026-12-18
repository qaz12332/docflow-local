<?php

namespace App\Livewire;

use App\Mail\DocumentMail;
use App\Models\CompanySetting;
use App\Models\Document;
use App\Services\DocumentPdf;
use App\Support\CompanyBrand;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class EmailDocument extends Component
{
    public Document $document;

    public string $to = '';
    public string $subject = '';
    public string $body = '';

    public ?string $statusMessage = null;
    public bool $sent = false;

    /**
     * 路由模型绑定注入 Document；预填收件人（客户邮箱）、主题、正文。
     */
    public function mount(Document $document): void
    {
        $this->document = $document;

        $meta = config("document_types.types.{$document->type}", []);
        $label = $meta['label'] ?? '业务单据';
        $customerName = $document->customer?->name ?? '';
        // 白牌化：邮件主题前缀与落款读客户公司名；未设置时用中性系统名。
        $companyName = trim((string) (CompanySetting::current()?->company_name ?? ''));
        $signatureName = $companyName !== '' ? $companyName : CompanyBrand::appName();

        $this->to = $document->customer?->email ?? '';
        $this->subject = '【' . $signatureName . '】' . ($document->title ?: $label) . ' ' . $document->doc_no;
        $this->body = "您好：\n\n"
            . "附件为 {$label}（单据号 {$document->doc_no}），请查收并打印盖章回传（如需）。\n\n"
            . "如有疑问请随时与我们联系。\n\n"
            . "此致\n"
            . ($customerName ? $customerName . "\n" : '')
            . $signatureName;
    }

    public function send(): void
    {
        $this->validate([
            'to'      => 'required|email',
            'subject' => 'required|string|max:255',
            'body'    => 'required|string',
        ]);

        // 未配置发件邮箱且当前为 log 模式（.env 默认）时，不发送“假成功”
        $mailRoot = Mail::getFacadeRoot();
        if (config('mail.default') === 'log'
            && ! $mailRoot instanceof \Illuminate\Support\Testing\Fakes\MailFake) {
            $this->statusMessage = '尚未配置发件邮箱：请先到「系统设置 → 邮件设置」填写 SMTP 后再发送。';
            $this->sent = false;
            return;
        }

        try {
            // 服务端渲染 PDF（含中文字体子集）
            $pdf = app(DocumentPdf::class)->render($this->document);
            $filename = $this->document->doc_no . '.pdf';

            Mail::to($this->to)->send(
                new DocumentMail($pdf, $filename, $this->subject, $this->body)
            );

            $this->statusMessage = '邮件已发送至 ' . $this->to;
            $this->sent = true;
        } catch (\Throwable $e) {
            $this->statusMessage = '发送失败：' . $e->getMessage();
            $this->sent = false;
        }
    }

    public function render(): View
    {
        return view('livewire.email-document');
    }
}
