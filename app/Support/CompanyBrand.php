<?php

namespace App\Support;

use App\Models\CompanySetting;

/**
 * 白牌化品牌文案统一出口。
 *
 * 所有「公司名 / 系统名」展示都走这里，避免各视图散落硬编码品牌。
 * 约定：
 * - 客户已在「系统设置」填写公司名称时，原样展示客户名称（现场数据零影响）；
 * - 未填写时展示 config('app.company_fallback') 的中性提示，并触发首次引导弹窗；
 * - 系统名称（浏览器标题、侧边栏等）使用中性产品名 config('app.app_display_name')，
 *   不随公司名变化，保证不同客户部署页面结构一致。
 */
final class CompanyBrand
{
    /** 未设置公司名时的中性兜底文案配置键。 */
    public const FALLBACK_KEY = 'app.company_fallback';

    /** 中性系统名称配置键。 */
    public const APP_NAME_KEY = 'app.app_display_name';

    /** 配置缺失时的硬兜底（仅防御性，不应被触发）。 */
    private const DEFAULT_FALLBACK = '请到系统设置填写公司名称';

    private const DEFAULT_APP_NAME = '文档管理系统';

    /** 首次引导的 sessionStorage 关闭标记键。 */
    public const SETUP_DISMISS_KEY = 'docflow.company_setup_dismissed';

    /**
     * 中性系统名称（浏览器标题、侧边栏品牌、手机端标题）。
     */
    public static function appName(): string
    {
        $name = trim((string) config(self::APP_NAME_KEY, self::DEFAULT_APP_NAME));

        return $name !== '' ? $name : self::DEFAULT_APP_NAME;
    }

    /**
     * 未填写公司名时的中性提示语。
     */
    public static function fallbackName(): string
    {
        $name = trim((string) config(self::FALLBACK_KEY, self::DEFAULT_FALLBACK));

        return $name !== '' ? $name : self::DEFAULT_FALLBACK;
    }

    /**
     * 展示用公司名称：已设置返回客户原名，否则返回中性提示。
     *
     * @param  CompanySetting|null  $company  可选，避免调用方重复查询
     */
    public static function displayName(?CompanySetting $company = null): string
    {
        $company ??= CompanySetting::current();
        $name = trim((string) ($company?->company_name ?? ''));

        return $name !== '' ? $name : self::fallbackName();
    }

    /**
     * 判断是否存在有效公司名（首次登录引导的唯一判定标准）。
     *
     * @param  CompanySetting|null  $company  可选，避免调用方重复查询
     */
    public static function hasCompanyName(?CompanySetting $company = null): bool
    {
        $company ??= CompanySetting::current();

        return trim((string) ($company?->company_name ?? '')) !== '';
    }
}
