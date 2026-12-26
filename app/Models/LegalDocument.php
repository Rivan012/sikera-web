<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalDocument extends Model
{
    public const TYPE_TERMS_CONDITIONS = 'terms_conditions';

    public const TYPE_PRIVACY_POLICY = 'privacy_policy';

    public const TYPE_INFORMED_CONSENT_PSP = 'informed_consent_psp';

    /**
     * @var list<string>
     */
    public const REQUIRED_TYPES = [
        self::TYPE_TERMS_CONDITIONS,
        self::TYPE_PRIVACY_POLICY,
        self::TYPE_INFORMED_CONSENT_PSP,
    ];

    /**
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        self::TYPE_TERMS_CONDITIONS => 'Syarat dan Ketentuan',
        self::TYPE_PRIVACY_POLICY => 'Kebijakan Privasi',
        self::TYPE_INFORMED_CONSENT_PSP => 'Lembar Informed Consent dan PSP',
    ];

    /**
     * @var array<string, string>
     */
    public const TYPE_DEFAULT_TITLES = [
        self::TYPE_TERMS_CONDITIONS => 'Syarat dan Ketentuan Penggunaan SIKERA',
        self::TYPE_PRIVACY_POLICY => 'Kebijakan Privasi Data Pengguna SIKERA',
        self::TYPE_INFORMED_CONSENT_PSP => 'Lembar Informed Consent dan Penjelasan Sebelum Persetujuan (PSP)',
    ];

    protected $fillable = [
        'type',
        'title',
        'version',
        'description',
        'pdf_path',
        'pdf_original_name',
        'pdf_size',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pdf_size' => 'integer',
        ];
    }

    /**
     * @return HasMany<UserLegalConsent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(UserLegalConsent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function labelForType(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? $type;
    }

    public static function orderForType(string $type): int
    {
        $index = array_search($type, self::REQUIRED_TYPES, true);

        return $index === false ? count(self::REQUIRED_TYPES) : $index;
    }

    public function typeLabel(): string
    {
        return self::labelForType($this->type);
    }

    public function formattedPdfSize(): ?string
    {
        if (! $this->pdf_size || $this->pdf_size <= 0) {
            return null;
        }

        if ($this->pdf_size >= 1048576) {
            return number_format($this->pdf_size / 1048576, 2, ',', '.').' MB';
        }

        return max(1, (int) round($this->pdf_size / 1024)).' KB';
    }
}
