<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmergencyHotline extends Model
{
    protected $fillable = [
        'name',
        'category',
        'phone_number',
        'whatsapp_number',
        'address',
        'operating_hours',
        'description',
    ];

    public static function extractDigits(?string $raw): string
    {
        return preg_replace('/\D+/', '', (string) ($raw ?? '')) ?? '';
    }

    public static function isVerifiedContactNumber(?string $raw): bool
    {
        $digits = self::extractDigits($raw);

        if (strlen($digits) < 7) {
            return false;
        }

        // Seeded placeholder sequences such as 0812-7890-1234 must not render as live emergency links.
        $placeholderPatterns = ['78901234', '1234567', '67894321', '000000'];
        foreach ($placeholderPatterns as $pattern) {
            if (str_contains($digits, $pattern)) {
                return false;
            }
        }

        return true;
    }

    public function isVerifiedPhone(): bool
    {
        return self::isVerifiedContactNumber($this->phone_number);
    }

    public function telHref(): ?string
    {
        if (! $this->isVerifiedPhone()) {
            return null;
        }

        return 'tel:'.self::extractDigits($this->phone_number);
    }

    public function isVerifiedWhatsapp(): bool
    {
        return self::isVerifiedContactNumber($this->whatsapp_number);
    }

    public function whatsappHref(): ?string
    {
        if (! $this->isVerifiedWhatsapp()) {
            return null;
        }

        $digits = self::extractDigits($this->whatsapp_number);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits;
    }
}
