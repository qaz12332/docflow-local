<?php

namespace App\Livewire;

use App\Models\BrandAsset;
use App\Models\CompanySetting;
use App\Models\MailSetting;
use App\Services\BrandAssetService;
use App\Support\MailConfig;
use App\Support\MailTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Settings extends Component
{
    use WithFileUploads;

    public ?CompanySetting $setting = null;

    public string $company_name = '';
    public string $brand_name = '';
    public ?string $tax_number = '';
    public ?string $address = '';
    public ?string $phone = '';
    public ?string $fax = '';
    public ?string $email = '';
    public ?string $bank_name = '';
    public ?string $bank_account = '';

    // —— 品牌资产上传状态 ——
    /** Logo 上传（含替换）。 */
    public $logoUpload = null;
    /** 通用资产上传（证照 / 印章）。 */
    public $assetUpload = null;
    /** 当前上传目标 kind：BrandAssetService::KINDS 之一。 */
    public string $assetKind = 'license_business';
    /** 上传时的命名/备注。 */
    public ?string $assetLabel = '';
    /** 自定义证照类型名称（assetKind=custom 时必填，复用 brand_assets.label 存储）。 */
    public string $customKindLabel = '';
    /** 行内改名：asset_id => 新名称。 */
    public array $editAssetLabel = [];

    public bool $saved = false;

    // —— 邮件设置（发件邮箱 / SMTP，v5.6.0）——
    public string $mail_host = '';
    public string $mail_port = '465';
    public string $mail_encryption = 'ssl';
    public string $mail_username = '';
    public string $mail_password = '';
    public string $mail_from_address = '';
    public string $mail_from_name = '';
    public bool $mail_configured = false;
    public string $mail_test_to = '';
    public ?string $mail_test_result = null;
    public bool $mail_test_ok = false;

    // —— 邮件正文模板（v5.7.0）——
    public string $template_type = 'quotation';
    public string $template_subject = '';
    public string $template_body = '';
    public ?string $template_message = null;

    protected function rules(): array
    {
        return [
            'company_name' => 'required|string|max:120',
            'brand_name'   => 'nullable|string|max:60',
            'tax_number'   => 'nullable|string|max:60',
            'address'      => 'nullable|string|max:255',
            'phone'        => 'nullable|string|max:60',
            'fax'          => 'nullable|string|max:60',
            'email'        => 'nullable|email|max:120',
            'bank_name'    => 'nullable|string|max:120',
            'bank_account' => 'nullable|string|max:60',
        ];
    }

    public function mount(): void
    {
        $this->setting = CompanySetting::find(1) ?? new CompanySetting();
        $this->company_name = (string) ($this->setting->company_name ?? '');
        $this->brand_name   = (string) ($this->setting->brand_name ?? '');
        $this->tax_number   = $this->setting->tax_number;
        $this->address      = $this->setting->address;
        $this->phone        = $this->setting->phone;
        $this->fax          = $this->setting->fax;
        $this->email        = $this->setting->email;
        $this->bank_name    = $this->setting->bank_name;
        $this->bank_account = $this->setting->bank_account;

        // 邮件设置回填（密码/授权码不回显）
        $mail = MailSetting::current();
        $this->mail_configured = $mail !== null && trim((string) $mail->host) !== '';
        if ($mail) {
            $this->mail_host = (string) ($mail->host ?? '');
            $this->mail_port = (string) ($mail->port ?: 465);
            $this->mail_encryption = (string) ($mail->encryption ?: 'ssl');
            $this->mail_username = (string) ($mail->username ?? '');
            $this->mail_from_address = (string) ($mail->from_address ?? '');
            $this->mail_from_name = (string) ($mail->from_name ?? '');
        }

        // 邮件模板：默认显示第一个启用的单据类型（报价单）
        $types = MailTemplate::types();
        if ($types !== [] && ! array_key_exists($this->template_type, $types)) {
            $this->template_type = (string) array_key_first($types);
        }
        $this->loadMailTemplate();
    }

    /** v5.7.0：载入当前选中单据类型的邮件模板（自定义优先，否则默认模板）。 */
    public function loadMailTemplate(): void
    {
        $tpl = MailTemplate::template($this->template_type);
        $this->template_subject = $tpl['subject'];
        $this->template_body = $tpl['body'];
    }

    /** 切换单据类型时刷新模板输入框。 */
    public function updatedTemplateType(): void
    {
        $this->template_message = null;
        $this->loadMailTemplate();
    }

    /** v5.7.0：保存当前类型的自定义邮件主题与正文模板。 */
    public function saveMailTemplate(): void
    {
        $this->validate([
            'template_type' => 'required|string',
            'template_subject' => 'required|string|max:255',
            'template_body' => 'required|string|max:10000',
        ], [
            'template_subject.required' => '请填写邮件主题模板',
            'template_body.required' => '请填写邮件正文模板',
        ]);

        $mail = MailSetting::current();
        $templates = is_array($mail?->templates) ? $mail->templates : [];
        $templates[$this->template_type] = [
            'subject' => trim($this->template_subject),
            'body' => str_replace("\r\n", "\n", trim($this->template_body)),
        ];

        $row = $mail ?? new MailSetting();
        $row->id = 1;
        $row->templates = $templates;
        $row->save();

        $this->loadMailTemplate();
        $this->template_message = '模板已保存，之后发该类型单据邮件会自动套用。';
    }

    /** v5.7.0：恢复当前单据类型为系统默认模板（清除自定义覆盖）。 */
    public function resetMailTemplate(): void
    {
        $mail = MailSetting::current();
        $templates = is_array($mail?->templates) ? $mail->templates : [];
        if (array_key_exists($this->template_type, $templates)) {
            unset($templates[$this->template_type]);
            $mail->templates = $templates;
            $mail->save();
        }

        $this->loadMailTemplate();
        $this->template_message = '已恢复为系统默认模板。';
    }

    /**
     * v5.6.0：保存发件邮箱（SMTP）设置。
     *
     * 密码/授权码留空 = 保持已保存的值不变；填写 = 替换。保存后立即生效（并加密入库）。
     */
    public function saveMailSettings(): void
    {
        $this->validate([
            'mail_host' => 'required|string|max:190',
            'mail_port' => 'required|integer|min:1|max:65535',
            'mail_encryption' => 'required|in:ssl,tls,none',
            'mail_username' => 'nullable|string|max:190',
            'mail_password' => 'nullable|string|max:500',
            'mail_from_address' => 'nullable|email|max:190',
            'mail_from_name' => 'nullable|string|max:120',
        ], [
            'mail_host.required' => '请填写 SMTP 服务器',
            'mail_port.required' => '请填写端口',
            'mail_port.integer' => '端口必须是数字',
        ]);

        $existing = MailSetting::current();
        $password = $this->mail_password !== ''
            ? $this->mail_password
            : (string) ($existing?->password ?? '');

        MailSetting::updateOrCreate(
            ['id' => 1],
            [
                'host' => trim($this->mail_host),
                'port' => (int) $this->mail_port,
                'encryption' => $this->mail_encryption,
                'username' => trim($this->mail_username) !== '' ? trim($this->mail_username) : null,
                'password' => $password !== '' ? $password : null,
                'from_address' => trim($this->mail_from_address) !== '' ? trim($this->mail_from_address) : null,
                'from_name' => trim($this->mail_from_name) !== '' ? trim($this->mail_from_name) : null,
            ]
        );

        $this->mail_password = '';
        $this->mail_configured = true;
        $this->mail_test_result = null;
        MailConfig::apply();
        $this->dispatch('notify', message: '邮件设置已保存');
    }

    /** v5.6.0：用当前表单里的 SMTP 配置发一封测试邮件（不要求先保存）。 */
    public function sendTestMail(): void
    {
        $this->validate([
            'mail_host' => 'required|string|max:190',
            'mail_port' => 'required|integer|min:1|max:65535',
            'mail_encryption' => 'required|in:ssl,tls,none',
            'mail_test_to' => 'required|email|max:190',
            'mail_from_address' => 'nullable|email|max:190',
        ], [
            'mail_test_to.required' => '请填写测试收件人邮箱',
            'mail_test_to.email' => '测试收件人邮箱格式不正确',
            'mail_host.required' => '请填写 SMTP 服务器',
        ]);

        $existing = MailSetting::current();
        $password = $this->mail_password !== ''
            ? $this->mail_password
            : (string) ($existing?->password ?? '');

        MailConfig::applyValues([
            'host' => trim($this->mail_host),
            'port' => (int) $this->mail_port,
            'encryption' => $this->mail_encryption,
            'username' => trim($this->mail_username),
            'password' => $password,
            'from_address' => trim($this->mail_from_address),
            'from_name' => trim($this->mail_from_name),
        ]);

        try {
            Mail::raw(
                "这是一封测试邮件，用于验证发件邮箱（SMTP）配置是否可用。\n\n发送时间：" . now()->format('Y-m-d H:i:s'),
                function ($message): void {
                    $message->to(trim($this->mail_test_to))
                        ->subject('发件邮箱测试邮件');
                }
            );
            $this->mail_test_ok = true;
            $this->mail_test_result = '测试邮件已发送至 ' . trim($this->mail_test_to) . '，请到收件箱查收（可能在垃圾箱）。';
        } catch (\Throwable $e) {
            $this->mail_test_ok = false;
            $this->mail_test_result = '发送失败：' . $e->getMessage();
        }
    }

    public function save(): void
    {
        $this->validate();

        CompanySetting::updateOrCreate(
            ['id' => 1],
            [
                'company_name' => $this->company_name,
                'brand_name'   => $this->brand_name ?: null,
                'tax_number'   => $this->tax_number ?: null,
                'address'      => $this->address ?: null,
                'phone'        => $this->phone ?: null,
                'fax'          => $this->fax ?: null,
                'email'        => $this->email ?: null,
                'bank_name'    => $this->bank_name ?: null,
                'bank_account' => $this->bank_account ?: null,
            ]
        );

        $this->setting = CompanySetting::find(1);
        $this->saved = true;
        $this->dispatch('notify', message: '公司信息已保存');
    }

    /**
     * 上传 Logo：走 brand_assets 默认 logo，同时兼容回写 company_settings.logo_path，
     * 保证旧 print/pdf 视图读 logo_path 时也能即时看到新图。
     */
    public function uploadLogo(): void
    {
        $this->assetKind = BrandAssetService::KINDS[0]; // logo
        $this->uploadAsset();

        $asset = app(BrandAssetService::class)->default('logo');
        if ($asset) {
            CompanySetting::updateOrCreate(['id' => 1], ['logo_path' => $asset->file_path]);
            $this->setting = CompanySetting::find(1);
        }
    }

    /**
     * 上传证照 / 印章：只登记到 brand_assets，绝不写 company_settings 的表头字段。
     * （硬约束：证照上传前后表头内容逐字一致、不参与单据生成。）
     */
    public function uploadAsset(): void
    {
        $this->validate([
            'assetKind' => 'required|in:' . implode(',', BrandAssetService::KINDS),
            'assetUpload' => 'required|file|max:10240',
            'assetLabel' => 'nullable|string|max:120',
            'customKindLabel' => 'required_if:assetKind,custom|nullable|string|max:120',
        ]);

        /** @var UploadedFile $file */
        $file = $this->assetUpload;
        // 自定义证照把用户命名的类型名写进既有 label 列；其余种类保持原有行为逐字不变。
        $label = $this->assetKind === 'custom' ? $this->customKindLabel : $this->assetLabel;
        app(BrandAssetService::class)->upload($this->assetKind, $file, $label);

        $this->assetUpload = null;
        $this->assetLabel = '';
        $this->customKindLabel = '';
        $this->dispatch('notify', message: '文件已上传');
    }

    /**
     * 指定 kind 上传（证照/各类印章卡片各自固定种类，避免共用一个下拉造成误传）。
     */
    public function uploadAssetFor(string $kind): void
    {
        $this->assetKind = $kind;
        $this->uploadAsset();
    }

    /**
     * 行内改命名/备注。
     */
    public function saveAssetLabel(int $id): void
    {
        $label = (string) ($this->editAssetLabel[$id] ?? '');
        app(BrandAssetService::class)->saveLabel($id, $label);
        $this->dispatch('notify', message: '名称已保存');
    }

    /**
     * 设为同类默认（同类互斥，事务内完成）。
     */
    public function setDefaultAsset(int $id): void
    {
        app(BrandAssetService::class)->makeDefault($id);
        $this->dispatch('notify', message: '已设为默认');
    }

    /**
     * 删除资产（软删保留物理文件；若删的是默认章，同类剩余首条在事务内自动顶上）。
     */
    public function removeAsset(int $id): void
    {
        app(BrandAssetService::class)->remove($id);
        unset($this->editAssetLabel[$id]);
        $this->dispatch('notify', message: '已删除');
    }

    /**
     * 备份/还原统一在「备份管理」页（backups.index）完成：
     * 那里同时支持数据库快照与自包含全量包，并复用 RestoreService 的安全校验。
     */
    public function render(): View
    {
        $service = app(BrandAssetService::class);
        $assetsByKind = [];
        foreach (BrandAssetService::KINDS as $kind) {
            $assetsByKind[$kind] = $service->assets($kind);
        }

        $logoAsset = $service->default('logo') ?: $assetsByKind['logo']->first();

        // 系统内置默认章来自 config/document_types.php 的 stamps（public disk 下的固定文件），
        // 不在 brand_assets 表中。仅当物理文件真实存在时把 URL 传给视图，
        // 缺失时传 null，视图据此优雅降级（本地/测试环境常见，客户现场随包提供）。
        $defaultSeals = [];
        foreach (['seal_business' => 'business', 'seal_finance' => 'finance', 'seal_warehouse' => 'warehouse'] as $sealKind => $stampKey) {
            $path = config("document_types.stamps.{$stampKey}");
            $defaultSeals[$sealKind] = is_string($path) && $path !== '' && Storage::disk('public')->exists($path)
                ? ['url' => asset('storage/' . $path), 'file_name' => basename($path)]
                : null;
        }

        return view('livewire.settings', [
            'setting'      => $this->setting,
            'assetsByKind' => $assetsByKind,
            'logoAsset'    => $logoAsset,
            'assetKinds'   => BrandAssetService::KINDS,
            'defaultSeals' => $defaultSeals,
        ]);
    }
}
