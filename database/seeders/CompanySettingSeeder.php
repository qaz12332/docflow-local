<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

/**
 * 公司设置初始化（v5.0.0 白牌化）。
 *
 * 不再写入任何具体客户的公司名/税号/地址/银行/LOGO 等真实资料；
 * 新客户首次登录由引导弹窗提示到系统设置自行填写。
 *
 * 先查再建而非 updateOrCreate：现场已有公司设置时重跑 seeder 绝不覆盖客户数据，
 * 这是「现有客户零影响」的硬约束。id=1 是 CompanySetting::current() 的约定，
 * 由于 id 不在模型 fillable 中，新建时显式赋值而不走批量赋值。
 */
class CompanySettingSeeder extends Seeder
{
    public function run(): void
    {
        if (CompanySetting::find(1) !== null) {
            return;
        }

        $setting = new CompanySetting();
        $setting->id = 1;
        $setting->fill([
            'company_name' => '',
            'brand_name'    => null,
            'tax_number'    => null,
            'address'       => null,
            'phone'         => null,
            'fax'           => null,
            'email'         => null,
            'bank_name'     => null,
            'bank_account'  => null,
            'logo_path'     => null,
            'seals'         => null,
        ]);
        $setting->save();
    }
}
