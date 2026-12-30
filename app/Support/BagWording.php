<?php

namespace App\Support;

/**
 * Notification wording that fits what the bag is for (a gym bag is not a trip).
 */
class BagWording
{
    private const TYPES = [
        'عمل' => ['icon' => '💼', 'ar' => 'رحلة العمل', 'en' => 'Your business trip'],
        'سياحة' => ['icon' => '✈️', 'ar' => 'رحلتك', 'en' => 'Your trip'],
        'عائلية' => ['icon' => '👨‍👩‍👧', 'ar' => 'رحلتك العائلية', 'en' => 'Your family trip'],
        'علاج' => ['icon' => '🏥', 'ar' => 'موعدك العلاجي', 'en' => 'Your medical appointment'],
        'الجيم' => ['icon' => '🏋️', 'ar' => 'تمرينك', 'en' => 'Your workout'],
    ];

    private const DEFAULT = ['icon' => '🎒', 'ar' => 'موعدك', 'en' => 'Your appointment'];

    public static function event(?string $tripType, string $lang): string
    {
        return self::forType($tripType)[$lang === 'en' ? 'en' : 'ar'];
    }

    public static function reminderTitle(?string $tripType, string $lang): string
    {
        return self::forType($tripType)['icon'] . ' ' . ($lang === 'en' ? 'Bag reminder' : 'تذكير بحقيبتك');
    }

    public static function reminderBody(?string $tripType, string $bagName, int $days, string $date, string $lang): string
    {
        $event = self::event($tripType, $lang);

        if ($lang === 'en') {
            $when = match (true) {
                $days <= 0 => 'is today',
                $days === 1 => "is tomorrow ({$date})",
                default => "is in {$days} days ({$date})",
            };

            return "{$event} {$when}. Don't forget to complete your bag \"{$bagName}\".";
        }

        $when = match (true) {
            $days <= 0 => 'اليوم',
            $days === 1 => "غدًا ({$date})",
            $days === 2 => "بعد يومين ({$date})",
            $days <= 10 => "بعد {$days} أيام ({$date})",
            default => "بعد {$days} يومًا ({$date})",
        };

        return "{$event} {$when}. لا تنسَ إكمال حقيبتك «{$bagName}».";
    }

    private static function forType(?string $tripType): array
    {
        return self::TYPES[$tripType] ?? self::DEFAULT;
    }
}
