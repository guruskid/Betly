<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['platform.tagline', 'Football intelligence, not guesswork.', 'string', 'general', 'Short brand statement shown in the footer.', true],
            ['platform.support_email', 'support@betly.test', 'string', 'general', 'Public support contact.', true],
            ['football.data_mode', config('football.active_key') ? 'live' : 'demo', 'string', 'football', 'live or demo — shown as a transparency badge.', true],
            ['football.refresh_minutes', '15', 'integer', 'football', 'How often scheduled jobs refresh fixtures.', false],
            ['ai.minimum_probability', '40', 'integer', 'ai', 'Recommendations below this probability are filtered out.', true],
            ['ai.high_confidence', '70', 'integer', 'ai', 'Relative confidence score required for High.', false],
            ['ai.medium_confidence', '45', 'integer', 'ai', 'Relative confidence score required for Medium.', false],
            ['ai.experimental_notice', 'Predictions are experimental statistical estimates while the model is calibrated on limited data. They are not guarantees.', 'string', 'ai', 'Shown beside experimental predictions.', true],
            ['responsible_gambling.notice', 'Betly is an analytics platform, not a bookmaker. Football is unpredictable. Never stake money you cannot afford to lose. If gambling stops being fun, take a break and seek support.', 'string', 'responsible_gambling', 'Displayed on public pages and slips.', true],
            ['responsible_gambling.helpline', 'Gambling therapy support: visit gamblingtherapy.org or contact your local helpline.', 'string', 'responsible_gambling', 'Support resource.', true],
            ['bookmaker.manual_fallback', 'Direct booking-code creation requires authorised bookmaker API access. Until then, copy each selection into the bookmaker and use their own share-slip feature. Betly never invents booking codes.', 'string', 'bookmaker', 'Explains the manual transfer fallback.', true],
        ];

        foreach ($settings as [$key, $value, $type, $group, $description, $isPublic]) {
            SystemSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => (string) $value,
                    'type' => $type,
                    'group' => $group,
                    'description' => $description,
                    'is_public' => $isPublic,
                ],
            );
        }
    }
}
