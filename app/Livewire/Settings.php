<?php

namespace App\Livewire;

use App\Models\CompanySetting;
use App\Services\BackupService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Settings extends Component
{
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

    public bool $saved = false;

    /** 在线云端备份令牌：仅输入态，保存后立即清空，绝不回显到浏览器。 */
    public string $github_token = '';
    public string $github_token_masked = '';
    public string $github_token_updated_at = '';
    public bool $backup_token_saved = false;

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

        $this->refreshBackupTokenState();
    }

    /**
     * 保存云端备份令牌：格式校验 → 加密落盘（storage/app，挂载卷内）→ 立即生效。
     * 不联网验证，避免保存卡住；明文不入日志、不写 .env、不回显。
     */
    public function saveBackupToken(): void
    {
        $token = trim($this->github_token);
        if (strlen($token) < 40 || strlen($token) > 255 || ! str_starts_with($token, 'github_pat_')) {
            $this->addError('github_token', '令牌格式不正确：需以 github_pat_ 开头，长度 40～255 位');

            return;
        }

        try {
            BackupService::storeToken($token);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', message: '令牌保存失败，请检查 storage 目录写入权限', type: 'error');

            return;
        }

        // 关键：清空输入态，避免 Livewire 快照 / 重渲染把明文带回浏览器
        $this->github_token = '';
        $this->resetErrorBag('github_token');
        $this->refreshBackupTokenState();
        $this->backup_token_saved = true;
        $this->dispatch('notify', message: '云端备份令牌已保存并加密存储');
    }

    /**
     * 清除在线令牌：删除密文文件，后续自动回退到环境变量 BACKUP_GITHUB_TOKEN。
     */
    public function clearBackupToken(): void
    {
        try {
            BackupService::clearStoredToken();
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', message: '令牌清除失败，请检查 storage 目录权限', type: 'error');

            return;
        }

        $this->github_token = '';
        $this->resetErrorBag('github_token');
        $this->refreshBackupTokenState();
        $this->backup_token_saved = false;
        $this->dispatch('notify', message: '已清除云端令牌，将回退到环境变量配置');
    }

    /**
     * 只刷新脱敏尾号与更新时间，任何情况下都不把明文载入组件状态。
     */
    protected function refreshBackupTokenState(): void
    {
        $this->github_token_masked = BackupService::maskedStoredToken();
        $timestamp = BackupService::storedTokenUpdatedAt();
        $this->github_token_updated_at = $timestamp === null ? '' : date('Y-m-d H:i:s', $timestamp);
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

        $this->saved = true;
        $this->dispatch('notify', message: '公司信息已保存');
    }

    /**
     * 备份/还原统一在「备份管理」页（backups.index）完成：
     * 那里同时支持数据库快照与自包含全量包，并复用 RestoreService 的安全校验。
     */
    public function render()
    {
        return view('livewire.settings', ['setting' => $this->setting]);
    }
}
