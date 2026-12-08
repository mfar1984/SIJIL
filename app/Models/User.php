<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles, LogsActivity, SoftDeletes;
    
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'role_id', 'status', 'phone', 'organization'])
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn(string $eventName) => "User {$eventName}");
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        // The profile page has always offered a picture upload; until now there was
        // no column to keep it in and nothing read the field.
        'profile_image',
        'password',
        // Written when a password is set, so password expiry has something to
        // measure against. Without it here, mass assignment would drop the value
        // silently and every account would keep counting from its creation date.
        'password_changed_at',
        'role_id', // This will be kept for backward compatibility
        'phone',
        'organization',
        'status',
        'last_login_at',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postcode',
        'country',
        'org_type',
        'org_name',
        'org_address_line1',
        'org_address_line2',
        'org_city',
        'org_state',
        'org_postcode',
        'org_country',
        'org_telephone',
        'org_fax',
        'org_email',
        'org_website',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            // Without this the column comes back as a string and any date
            // arithmetic on it fails. Password expiry compares against it.
            'password_changed_at' => 'datetime',
            // Package columns. NULL package_expires_at means Permanent. They are
            // deliberately not in $fillable: only PackageAssignment (admin) and
            // the purchase fulfilment write them, through forceFill().
            'package_started_at' => 'datetime',
            'package_expires_at' => 'datetime',
            'package_reminder_7d_sent_at' => 'datetime',
            'package_reminder_1d_sent_at' => 'datetime',
            'package_expired_logged_at' => 'datetime',
            // Certificate quota columns (see App\Support\CertificateQuota). Also
            // written only through forceFill().
            'certificate_quota_override' => 'integer',
            'certificate_quota_bonus' => 'integer',
            'certificate_quota_80_sent_at' => 'datetime',
            'certificate_quota_100_sent_at' => 'datetime',
            // Sub Administrator support. parent_id and password_must_change are
            // not fillable: only User Management writes them, through forceFill().
            'parent_id' => 'integer',
            'password_must_change' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Any new password the holder sets clears a temporary one. The flag is
        // only kept when the same save sets it (a temporary password itself).
        static::saving(function (User $user) {
            if (array_key_exists('password_must_change', $user->getAttributes())
                && $user->isDirty('password')
                && ! $user->isDirty('password_must_change')
                && $user->password_must_change) {
                $user->password_must_change = false;
            }
        });
    }

    /**
     * The Sub Administrator this Organizer belongs to, if any.
     */
    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id')->withTrashed();
    }

    /**
     * The Organizer accounts under this Sub Administrator.
     */
    public function children()
    {
        return $this->hasMany(User::class, 'parent_id');
    }

    /**
     * The package this account holds, if any.
     */
    public function package()
    {
        return $this->belongsTo(Package::class);
    }
    
    /**
     * Get the role that owns the user (old relationship, kept for backward compatibility).
     */
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Get the events created by the user.
     */
    public function events()
    {
        return $this->hasMany(Event::class);
    }
    
    /**
     * Get the campaigns created by the user.
     */
    public function campaigns()
    {
        return $this->hasMany(Campaign::class);
    }
    
    // Note: The hasRole and hasPermission methods are now provided by the HasRoles trait
    // So we've removed the custom implementations here
}
