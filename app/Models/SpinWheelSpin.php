<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One spin of the spin & win wheel — see the 2026_11_29 migration. */
class SpinWheelSpin extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'visitor_token', 'segment_label', 'segment_type', 'coupon_code',
        'source_channel', 'source_campaign', 'landing_path', 'device', 'cart_value',
    ];

    protected $casts = ['cart_value' => 'decimal:2'];

    /** Record a spin; never throws into the shopper's request. */
    public static function log(array $segment, ?string $couponCode, float $cartValue): void
    {
        try {
            $token = request()->cookie('visitor_token');
            $src = Visit::attributionFor($token);

            static::create([
                'visitor_token' => $token ? substr((string) $token, 0, 40) : null,
                'segment_label' => mb_substr((string) ($segment['label'] ?? ''), 0, 40),
                'segment_type' => (string) ($segment['type'] ?? 'none'),
                'coupon_code' => $couponCode,
                'source_channel' => $src['source_channel'] ?? null,
                'source_campaign' => isset($src['source_campaign']) ? mb_substr((string) $src['source_campaign'], 0, 120) : null,
                'landing_path' => isset($src['landing_path']) ? mb_substr((string) $src['landing_path'], 0, 255) : null,
                'device' => \App\Support\DeviceDetector::parse(request()->userAgent())['device'] ?? null,
                'cart_value' => $cartValue,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
