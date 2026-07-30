<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

class CompanySettingSeeder extends Seeder
{
    public function run(): void
    {
        CompanySetting::updateOrCreate(
            ['id' => 1],
            [
                'company_name' => '东莞优镀表面技术有限公司',
                'brand_name'    => 'U-Plating',
                'tax_number'    => '91441900MABMFGU2X4',
                'address'       => '广东省东莞市沙田镇兴洲路63号103房',
                'phone'         => '137-9490-3043',
                'fax'           => null,
                'email'         => null,
                'bank_name'     => '中国工商银行股份有限公司东莞沙田环保城支行',
                'bank_account'  => '2010-0246-0900-0073-962',
                'logo_path'     => 'brand/logo.png',
                'seals'         => [
                    'finance'   => 'brand/seal-finance.jpg',
                    'warehouse' => 'brand/seal-warehouse.png',
                    'business'  => 'brand/seal-business.png',
                ],
            ]
        );
    }
}
