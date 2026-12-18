<?php

namespace App\Livewire;

use App\Mail\DocumentMail;
use App\Models\Document;
use App\Services\DocumentPdf;
use App\Support\MailTemplate;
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

        $this->to = $document->customer?->email ?? '';

        // v5.7.0：按单据类型套用模板（落款规范为 此致/敬礼！/公司名/联系方式；摘要用产品名称，不含金额）。
        $composed = MailTemplate::compose($document);
        $this->subject = $composed['subject'];
        $this->body = $composed['body'];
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
