<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\Document;
use App\Models\MailSetting;

/**
 * v5.7.0：单据邮件模板（默认模板 + 设置页自定义覆盖 + 占位符替换）。
 *
 * - 落款规范为「此致 / 敬礼！/ 公司名 / 电话 / 邮箱 / 日期」；
 * - 按单据类型分别措辞（报价单/送货单/合同/对账单/采购订单）；
 * - 主题与正文默认用「产品名称」而非金额；金额占位符不提供，避免隐私泄露。
 */
class MailTemplate
{
    /** 可在模板中使用的占位符说明（供设置页提示）。 */
    public static function placeholders(): array
    {
        return [
            '{公司名}', '{客户名}', '{单据类型}', '{单据号}', '{单据标题}', '{单据日期}',
            '{产品名称}', '{电话}', '{邮箱}', '{地址}', '{日期}',
        ];
    }

    /** 可编辑模板的单据类型（enabled 的），返回 type => label。 */
    public static function types(): array
    {
        $out = [];
        foreach ((array) config('document_types.types', []) as $key => $meta) {
            if (! empty($meta['enabled'])) {
                $out[$key] = (string) ($meta['label'] ?? $key);
            }
        }

        return $out;
    }

    /** 默认模板（config/mail_templates.php）；$type 为 null 返回全部。 */
    public static function defaults(?string $type = null): array
    {
        $cfg = (array) config('mail_templates', []);
        $types = (array) ($cfg['types'] ?? []);
        $fallback = (array) ($cfg['default'] ?? ['subject' => '', 'body' => '']);

        if ($type === null) {
            return $types + ['default' => $fallback];
        }

        return $types[$type] ?? $fallback;
    }

    /** 设置页保存过的自定义覆盖（templates JSON）。 */
    public static function overrides(): array
    {
        try {
            $raw = MailSetting::current()?->templates;
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($raw) ? $raw : [];
    }

    /** 某类型的最终模板（自定义优先，逐字段回退默认）。 */
    public static function template(string $type, ?array $overrides = null): array
    {
        $default = self::defaults($type);
        $overrides ??= self::overrides();
        $custom = is_array($overrides[$type] ?? null) ? $overrides[$type] : [];

        $subject = trim((string) ($custom['subject'] ?? ''));
        $body = (string) ($custom['body'] ?? '');

        return [
            'subject' => $subject !== '' ? $subject : (string) ($default['subject'] ?? ''),
            'body' => trim($body) !== '' ? $body : (string) ($default['body'] ?? ''),
        ];
    }

    /** 某类型是否已自定义。 */
    public static function isCustom(string $type, ?array $overrides = null): bool
    {
        $overrides ??= self::overrides();

        return ! empty($overrides[$type]['subject']) || trim((string) ($overrides[$type]['body'] ?? '')) !== '';
    }

    /** 为一张单据准备占位符取值。 */
    public static function variables(Document $doc): array
    {
        $company = CompanySetting::current();
        $companyName = trim((string) ($company?->company_name ?? ''));
        $data = is_array($doc->data) ? $doc->data : [];

        $customerName = $doc->customer?->name
            ?? ($data['customer_name'] ?? ($data['supplier_name'] ?? ($data['party_a_name'] ?? '')));

        $label = $doc->typeLabel();

        return [
            '{公司名}' => $companyName !== '' ? $companyName : CompanyBrand::appName(),
            '{客户名}' => (string) $customerName,
            '{单据类型}' => $label,
            '{单据号}' => (string) ($doc->doc_no ?? ''),
            '{单据标题}' => (string) ($doc->title ?: $label),
            '{单据日期}' => $doc->issued_date?->format('Y-m-d') ?? '',
            '{产品名称}' => self::productNames($doc),
            '{电话}' => (string) ($company?->phone ?? ''),
            '{邮箱}' => (string) ($company?->email ?? ''),
            '{地址}' => (string) ($company?->address ?? ''),
            '{日期}' => now()->format('Y-m-d'),
        ];
    }

    /** 单据内产品名称摘要：去重、最多 3 个、「、」连接，超出追加「 等」。 */
    public static function productNames(Document $doc): string
    {
        $data = is_array($doc->data) ? $doc->data : [];
        $rows = $data['items'] ?? [];

        $names = [];
        foreach ((array) $rows as $it) {
            if (! is_array($it)) {
                continue;
            }
            $name = trim((string) ($it['name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }
        $names = array_values(array_unique($names));
        if ($names === []) {
            return '';
        }

        $shown = array_slice($names, 0, 3);
        $text = implode('、', $shown);

        return count($names) > 3 ? $text . ' 等' : $text;
    }

    /** 用占位符渲染一段文本，并清理空占位符留下的悬空分隔符/空联系方式行。 */
    public static function render(string $text, array $vars): string
    {
        $out = strtr($text, $vars);

        // 悬空分隔符：如「客户名 · 」或「· ·」→ 去掉多余的「·」
        $out = preg_replace('/[ \t]*·[ \t]*(?=(?:·|[ \t]*$))/mu', '', $out) ?? $out;

        $lines = preg_split('/\R/u', $out) ?: [];
        $lines = array_map(static fn (string $l): string => rtrim($l), $lines);
        // 联系方式为空时整行去掉
        $lines = array_values(array_filter(
            $lines,
            static fn (string $l): bool => ! preg_match('/^(电话|邮箱|地址)[：:]\s*$/u', $l)
        ));

        $out = implode("\n", $lines);
        $out = preg_replace("/\n{3,}/u", "\n\n", $out) ?? $out;

        return trim($out);
    }

    /**
     * 直接给出某张单据的预填主题与正文（发邮件页使用）。
     *
     * @return array{subject:string, body:string}
     */
    public static function compose(Document $doc): array
    {
        $tpl = self::template((string) $doc->type);
        $vars = self::variables($doc);

        return [
            'subject' => self::render($tpl['subject'], $vars),
            'body' => self::render($tpl['body'], $vars),
        ];
    }
}
