<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 业务单据邮件：将服务端生成的 PDF 作为附件发送给客户。
 *
 * 发送方（from）取自 config/mail.php 的 MAIL_FROM_ADDRESS / MAIL_FROM_NAME。
 */
class DocumentMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $pdf         PDF 二进制内容
     * @param  string  $filename    附件文件名（含 .pdf）
     * @param  string  $subjectLine 邮件主题
     * @param  string  $bodyText    邮件正文（纯文本）
     */
    public function __construct(
        public string $pdf,
        public string $filename,
        public string $subjectLine,
        public string $bodyText,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.document',
            with: ['body' => $this->bodyText],
        );
    }

    /** 以内存数据形式附加 PDF，避免落盘临时文件。 */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, $this->filename)
                ->withMime('application/pdf'),
        ];
    }
}
