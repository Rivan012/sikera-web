<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ACTIVE_ROLES = ['mahasiswa', 'admin'];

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
}
