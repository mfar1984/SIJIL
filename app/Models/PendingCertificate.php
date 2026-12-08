<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate that was asked for while its Organizer's quota was used up.
 *
 * No number, no PDF, no email: the row only remembers who is waiting. When the
 * quota grows, PendingCertificateReleaser issues the oldest rows first and
 * marks them issued. An administrator or the owner may cancel one instead.
 */
class PendingCertificate extends Model
{
    public const WAITING = 'waiting';
    public const ISSUED = 'issued';
    public const CANCELLED = 'cancelled';

    public const SOURCE_BULK = 'bulk';
    public const SOURCE_AUTO = 'auto';

    protected $fillable = [
        'user_id', 'event_id', 'participant_id', 'template_id', 'requested_by',
        'source', 'status', 'certificate_id', 'issued_at', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('status', self::WAITING);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class)->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id')->withTrashed();
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }
}
