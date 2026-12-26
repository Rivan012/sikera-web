<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ACTIVE_ROLES = ['mahasiswa', 'admin'];

    public const TEMPAT_TINGGAL_KOS = 'Kos/Kontrakan/Asrama';

    public const TEMPAT_TINGGAL_KELUARGA = 'Bersama Orang Tua/Keluarga';

    /**
     * @var list<string>
     */
    public const TEMPAT_TINGGAL_OPTIONS = [
        self::TEMPAT_TINGGAL_KOS,
        self::TEMPAT_TINGGAL_KELUARGA,
    ];

    /**
     * @var list<string>
     */
    public const PENDIDIKAN_ORANG_TUA_OPTIONS = [
        'Tidak Sekolah / Tidak Tamat SD',
        'SD / MI / Sederajat',
        'SMP / MTs / Sederajat',
        'SMA / SMK / MA / Sederajat',
        'Diploma (D1/D2/D3/D4)',
        'Sarjana (S1)',
        'Magister (S2)',
        'Doktor (S3)',
    ];

    protected $attributes = [
        'role' => 'mahasiswa',
    ];

    protected $fillable = [
        'name',
        'initials',
        'email',
        'nim',
        'role',
        'usia',
        'menarche_age',
        'fakultas',
        'prodi',
        'gender',
        'agama',
        'pendidikan_terakhir',
        'tempat_tinggal',
        'pendidikan_terakhir_orang_tua',
        'pekerjaan_orang_tua',
        'is_biodata_filled',
        'pretest_completed',
        'posttest_completed',
        'all_modules_completed_at',
        'points',
        'streak_days',
        'last_activity_date',
        'password',
        'google_id',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_biodata_filled' => 'boolean',
            'pretest_completed' => 'boolean',
            'posttest_completed' => 'boolean',
            'all_modules_completed_at' => 'datetime',
            'last_activity_date' => 'date',
        ];
    }

    public function isMahasiswa(): bool
    {
        return $this->role === 'mahasiswa';
    }

    public function hasActiveRole(): bool
    {
        return in_array($this->role, self::ACTIVE_ROLES, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function needsBiodata(): bool
    {
        return $this->isMahasiswa() && ! $this->is_biodata_filled;
    }

    public function evaluations()
    {
        return $this->hasMany(EvaluationResponse::class);
    }

    public function periodLogs()
    {
        return $this->hasMany(PeriodLog::class);
    }

    public function bmiLogs()
    {
        return $this->hasMany(BmiLog::class);
    }

    public function moduleProgresses()
    {
        return $this->hasMany(ModuleProgress::class);
    }

    public function diaries()
    {
        return $this->hasMany(SecretDiary::class);
    }

    public function forumThreads()
    {
        return $this->hasMany(ForumThread::class);
    }

    public function dailyActivities()
    {
        return $this->hasMany(UserDailyActivity::class);
    }

    /**
     * @return HasOne<Rating, $this>
     */
    public function rating(): HasOne
    {
        return $this->hasOne(Rating::class);
    }

    /**
     * @return HasMany<UserLegalConsent, $this>
     */
    public function legalConsents(): HasMany
    {
        return $this->hasMany(UserLegalConsent::class);
    }
}
