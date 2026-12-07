<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'company_name', 'value' => 'Everland Group'],
            ['key' => 'company_address', 'value' => 'Tòa nhà Everland, Khu đô thị sinh thái, Hà Nội'],
            ['key' => 'company_phone', 'value' => '1900 6789'],
            ['key' => 'company_email', 'value' => 'hr@everland.vn'],
            ['key' => 'work_start', 'value' => '08:00'],
            ['key' => 'work_end', 'value' => '17:30'],
            ['key' => 'annual_leave_default', 'value' => '1'],
            ['key' => 'max_carry_over', 'value' => '5'],
            ['key' => 'ot_rate_weekday', 'value' => '1.5'],
            ['key' => 'ot_rate_weekend', 'value' => '2'],
            ['key' => 'ot_rate_holiday', 'value' => '3'],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
