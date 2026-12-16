<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use App\Enums\UserLevel;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasEncryptedRouteKey;
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'gender', 'date_of_birth', 'designation_id', 'designation_other', 'employee_id', 'mobile', 'email', 'password', 'level', 'status',
        'id_proof_path', 'id_proof_original_name', 'photo_path', 'failed_login_attempts', 'locked_until',
        'must_change_password', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'id_proof_path', 'photo_path'];

    /** 09-12-2026: a saved / deleted user refreshes the cached demo list on the login page. */
    protected static function booted(): void
    {
        $forget = function () {
            \Illuminate\Support\Facades\Cache::forget(\App\Http\Controllers\Auth\LoginController::DEMO_CACHE_KEY);
            \Illuminate\Support\Facades\Cache::forget(\App\Http\Controllers\Auth\LoginController::DEMO_CACHE_KEY.':admin'); // round 45
        };
        static::saved($forget);
        static::deleted($forget);

        // 16-12-2026 (round 59): a CRCC who becomes Active / Locked ends another CRCC's extra charge of their cluster; one who
        // leaves Active / Locked or Cluster level loses their own extra clusters (App\Services\CrccExtraClusters)
        static::updated(function (User $u) {
            if ($u->wasChanged(['status', 'level']) && ($u->level === UserLevel::Cluster || $u->getOriginal('level') === UserLevel::Cluster)) {
                app(\App\Services\CrccExtraClusters::class)->syncAfterUserChange($u);
            }
        });
        static::deleted(function (User $u) {
            if ($u->level === UserLevel::Cluster) {
                app(\App\Services\CrccExtraClusters::class)->syncAfterUserChange($u);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'level' => UserLevel::class,
            'status' => UserStatus::class,
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
            'date_of_birth' => 'date:Y-m-d',
        ];
    }

    /** 27-11-2026: date of birth rules (registration and the admin user page): 18 to 70 years old. */
    public const MIN_AGE = 18;

    public const MAX_AGE = 70;

    public static function dobRules(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'date_format:Y-m-d',
            'before_or_equal:'.now()->subYears(self::MIN_AGE)->toDateString(),
            'after_or_equal:'.now()->subYears(self::MAX_AGE)->toDateString()];
    }

    public static function dobMessages(): array
    {
        return [
            'date_of_birth.required' => 'Please enter your date of birth.',
            'date_of_birth.date_format' => 'Please enter the date of birth as a date (day, month, year).',
            'date_of_birth.before_or_equal' => 'You must be at least '.self::MIN_AGE.' years old.',
            'date_of_birth.after_or_equal' => 'Please check the year of birth (at most '.self::MAX_AGE.' years ago).',
        ];
    }

    /* ---------- Relations ---------- */

    public function designation() { return $this->belongsTo(MasterValue::class, 'designation_id'); }

    /** Modification V13 item 7: gender, used for the default photo when none is uploaded. */
    public const GENDERS = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'];

    /** Public placeholder image for a user without an uploaded photo (null = show initials). */
    public function defaultPhotoUrl(): ?string
    {
        return in_array($this->gender, ['male', 'female'], true) ? asset('img/avatar-'.$this->gender.'.svg') : null;
    }

    /**
     * 04-12-2026: the photo URL (uploaded photo through admin.users.photo, else the male / female default), null = initials.
     * Same rule as <x-user-avatar>; the map "my location" pin uses it (partials/page-user meta si-user-photo).
     */
    public function photoUrl(): ?string
    {
        return $this->photo_path
            ? route('admin.users.photo', ['user' => $this, 'v' => substr(md5($this->photo_path), 0, 8)])
            : $this->defaultPhotoUrl();
    }

    /** Master value code of the "Other" designation (Modification V7). */
    public const OTHER_DESIGNATION = 'other';

    /** 27-11-2026: emails are unique; stored trimmed and lower case, an empty one as null. */
    public function setEmailAttribute($value): void
    {
        $value = is_string($value) ? mb_strtolower(trim($value)) : $value;
        $this->attributes['email'] = $value === '' ? null : $value;
    }

    /** The designation to show:the typed text when "Other" was chosen, else the master label. */
    public function getDesignationLabelAttribute(): ?string
    {
        if ($this->designation?->code === self::OTHER_DESIGNATION && filled($this->designation_other)) {
            return $this->designation_other;
        }

        return $this->designation?->label;
    }

    public function jurisdictions() { return $this->hasMany(UserJurisdiction::class)->latest('start_date'); }

    public function currentJurisdiction()
    {
        return $this->hasOne(UserJurisdiction::class)->whereNull('end_date')->latestOfMany('start_date');
    }

    public function directPermissions()
    {
        return $this->belongsToMany(Permission::class, 'user_permissions')->withPivot('granted_by', 'granted_at');
    }

    public function registrationRequests() { return $this->hasMany(RegistrationRequest::class)->latest(); }

    public function inspections() { return $this->hasMany(Inspection::class, 'officer_id'); }

    /* ---------- Helpers ---------- */

    public function isStateAdmin(): bool
    {
        return $this->level === UserLevel::StateAdmin;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /* ---------- V16 (27-11-2026): user managers by designation ---------- */

    /** Designation codes that make an officer the user manager of their area. */
    public const DISTRICT_PROGRAMMER = 'district_programmer';

    public const BLOCK_MIS = 'block_mis';

    /** Designation id for a code, remembered for the request (no lazy load of the relation). */
    public static function designationIdFor(string $code): ?int
    {
        return \App\Support\RequestMemo::remember('designation-id:'.$code, fn () => MasterValue::idFor('designation', $code));
    }

    /** District level with the designation District Programmer. */
    public function isDistrictProgrammer(): bool
    {
        return $this->level === UserLevel::District && $this->designation_id
            && (int) $this->designation_id === static::designationIdFor(self::DISTRICT_PROGRAMMER);
    }

    /** Block level with the designation Block MIS. */
    public function isBlockMis(): bool
    {
        return $this->level === UserLevel::Block && $this->designation_id
            && (int) $this->designation_id === static::designationIdFor(self::BLOCK_MIS);
    }

    /** V16 item 1: only the State Admin, District Programmers and Block MIS handle users (list, approvals, reset password). */
    public function isUserManager(): bool
    {
        return $this->isStateAdmin() || $this->isDistrictProgrammer() || $this->isBlockMis();
    }

    /* ---------- 09-12-2026: VSK users may cover several districts ---------- */

    public function vskDistricts()
    {
        return $this->belongsToMany(District::class, 'vsk_districts')->withPivot('assigned_by')->withTimestamps();
    }

    /**
     * The districts a VSK user covers: the vsk_districts list plus the district of the current jurisdiction row
     * (memoized per request; an empty list for other levels).
     *
     * @return list<int>
     */
    /**
     * 16-12-2026 (round 59): a CRCC's clusters: the home cluster (current jurisdiction) first, then the vacant clusters
     * they hold as an extra charge (CrccExtraCluster, read from one cached map: no query). [] for other levels.
     *
     * @return list<int>
     */
    public function clusterIds(): array
    {
        if ($this->level !== UserLevel::Cluster) {
            return [];
        }

        return \App\Support\RequestMemo::remember('crcc-clusters.'.$this->getKey(), function () {
            $home = app(\App\Services\JurisdictionService::class)->current($this)?->cluster_id;
            $ids = $home ? [(int) $home] : [];

            return array_values(array_unique([...$ids, ...(CrccExtraCluster::map()[$this->getKey()] ?? [])]));
        });
    }

    /** 16-12-2026 (round 59): the current extra-charge clusters of a CRCC (rows, newest first). */
    public function extraClusters()
    {
        return $this->hasMany(CrccExtraCluster::class)->whereNull('end_date')->latest('start_date');
    }

    public function vskDistrictIds(): array
    {
        if ($this->level !== UserLevel::Vsk) {
            return [];
        }

        return \App\Support\RequestMemo::remember('vsk-districts.'.$this->getKey(), function () {
            $ids = \Illuminate\Support\Facades\DB::table('vsk_districts')->where('user_id', $this->getKey())->pluck('district_id')->map(fn ($v) => (int) $v)->all();
            $current = app(\App\Services\JurisdictionService::class)->current($this)?->district_id;
            if ($current) {
                $ids[] = (int) $current;
            }

            return array_values(array_unique($ids));
        });
    }

    public function hasPermission(string $slug): bool
    {
        return app(\App\Services\PermissionService::class)->has($this, $slug);
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))->filter()->take(2)
            ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    }
}
