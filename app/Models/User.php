<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'profile_picture_url',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_sub',
        'api_token_hash',
    ];

    /** Student profile linked to this login. */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /** Teaching profile for a user with the Tutor role. */
    public function tutor(): HasOne
    {
        return $this->hasOne(Tutor::class);
    }

    /** Staff details for an account with the Admin role. */
    public function admin(): HasOne
    {
        return $this->hasOne(Admin::class);
    }

    /** Students this parent account is authorized to access. */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'parent_student', 'parent_user_id', 'student_id')
            ->withTimestamps();
    }

    /** Audit records attributed to this account. */
    public function logs(): HasMany
    {
        return $this->hasMany(Log::class);
    }

    /** Audit integrity verification records initiated by this user. */
    public function auditVerifications(): HasMany
    {
        return $this->hasMany(AuditVerification::class, 'verified_by_user_id');
    }

    /** Parent-student link invitations created by this user. */
    public function parentLinkInvitations(): HasMany
    {
        return $this->hasMany(ParentLinkInvitation::class, 'created_by_user_id');
    }

    /** Identity fields consumed by the browser after either sign-in method. */
    public function portalIdentity(): array
    {
        [$number, $faculty] = match ($this->role) {
            UserRole::Student => [$this->student?->student_number, $this->student?->cohort?->programme?->faculty?->code],
            UserRole::Tutor => [$this->tutor?->staff_number, $this->tutor?->faculty?->code],
            UserRole::Admin => [$this->admin?->staff_number, $this->admin?->faculty?->code],
            default => [null, null],
        };

        return $this->only(['id', 'name', 'email', 'role']) + ['id_number' => $number, 'faculty' => $faculty];
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
        ];
    }
}
