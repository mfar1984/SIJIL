<?php

namespace App\Support;

use App\Mail\CertificateQuotaWarning;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\Notification;
use App\Models\Participant;
use App\Models\PendingCertificate;
use App\Models\User;
use App\Services\Payments\PaymentMailer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * How many certificates an Organizer may generate, and how many they have.
 *
 * The limit comes from the account's package (packages.certificate_quota),
 * replaced by users.certificate_quota_override when set, plus
 * users.certificate_quota_bonus. NULL at the end of that chain means
 * unlimited, which is what every account has until an administrator fills a
 * quota in: nothing changes for anyone by default. Administrators are never
 * limited.
 *
 * The period is the package period (package_started_at to package_expires_at).
 * A Permanent account with a quota uses a rolling year from its package start,
 * or its creation date, so the count resets on each anniversary.
 *
 * Every certificate created in the period counts, in the Recycle Bin or not:
 * a generated PDF is a generated PDF. The only exception is a certificate an
 * administrator deleted with "return the quota", recorded on the row.
 *
 * Participants are never limited: when the quota is used up, registrations
 * continue and the certificate request is kept as a PendingCertificate, to be
 * issued automatically when the quota grows.
 */
class CertificateQuota
{
    public const WAITING_MESSAGE = 'Certificate quota used up: this certificate is waiting for quota and will be issued automatically when the quota increases.';

    /**
     * @var array<int, array<string, mixed>|null>
     */
    private static array $summaries = [];

    public static function flush(?int $userId = null): void
    {
        if ($userId === null) {
            static::$summaries = [];
        } else {
            unset(static::$summaries[$userId]);
        }
    }

    /**
     * The account whose quota an event's certificates consume: the event owner.
     */
    public static function owner(?Event $event): ?User
    {
        if (! $event || ! $event->user_id) {
            return null;
        }

        return User::withTrashed()->with('package')->find($event->user_id);
    }

    /**
     * The number of certificates the account may generate per period, or null
     * for unlimited.
     *
     * An Organizer under a Sub Administrator has exactly its allocation
     * (certificate_quota_override). A Sub Administrator keeps what it has not
     * allocated (see SubAdminPool).
     */
    public static function limit(User $user): ?int
    {
        if (AccountScope::isManaged($user)) {
            $parent = AccountScope::parentOf($user);

            if ($parent && static::baseLimit($parent) === null) {
                return $user->certificate_quota_override === null ? null : (int) $user->certificate_quota_override;
            }

            return (int) ($user->certificate_quota_override ?? 0);
        }

        $base = static::baseLimit($user);

        if ($base !== null && AccountScope::isSubAdmin($user)) {
            return max(0, $base - SubAdminPool::allocated($user));
        }

        return $base;
    }

    /**
     * What the Administrator gave the account: the package quota, or the
     * per-account override, plus the bonus. Null for unlimited.
     */
    public static function baseLimit(User $user): ?int
    {
        try {
            if ($user->hasRole('Administrator')) {
                return null;
            }
        } catch (\Throwable) {
            // No roles table in a minimal test schema: treat as an Organizer.
        }

        $base = $user->certificate_quota_override;

        if ($base === null) {
            $base = $user->package?->certificate_quota;
        }

        if ($base === null) {
            return null;
        }

        return (int) $base + (int) ($user->certificate_quota_bonus ?? 0);
    }

    /**
     * The current quota period as [start, end]. The end is inclusive.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function period(User $user): array
    {
        // An Organizer under a Sub Administrator runs on the Sub Administrator's period.
        if (AccountScope::isManaged($user) && ($parent = AccountScope::parentOf($user))) {
            return static::period($parent);
        }

        $start = $user->package_started_at;
        $end = $user->package_expires_at;

        if ($start && $end) {
            return [Carbon::instance($start), Carbon::instance($end)];
        }

        // Permanent account: a rolling year from the anchor date.
        $anchor = Carbon::instance($start ?? $user->created_at ?? now()->startOfYear());
        $now = now();

        if ($anchor->gt($now)) {
            return [$anchor->copy(), $anchor->copy()->addYear()->subSecond()];
        }

        $years = (int) $anchor->diffInYears($now);
        $periodStart = $anchor->copy()->addYears($years);

        if ($periodStart->gt($now)) {
            $periodStart = $anchor->copy()->addYears(max(0, $years - 1));
        }

        return [$periodStart, $periodStart->copy()->addYear()->subSecond()];
    }

    /**
     * Certificates generated for this account's events in the current period,
     * Recycle Bin included, minus those whose quota an administrator returned.
     */
    public static function used(User $user, ?Carbon $start = null, ?Carbon $end = null): int
    {
        if ($start === null || $end === null) {
            [$start, $end] = static::period($user);
        }

        return Certificate::query()
            ->countsTowardsQuota()
            ->whereIn('event_id', Event::withTrashed()->where('user_id', $user->id)->select('id'))
            ->whereBetween('generated_at', [$start, $end])
            ->count();
    }

    public static function pending(User $user): int
    {
        return PendingCertificate::waiting()->where('user_id', $user->id)->count();
    }

    /**
     * null for an unlimited account; otherwise the figures the screens show.
     *
     * @return array{limit: int, used: int, remaining: int, pending: int, percent: int, start: Carbon, end: Carbon}|null
     */
    public static function summary(User $user): ?array
    {
        if (array_key_exists($user->id, static::$summaries)) {
            return static::$summaries[$user->id];
        }

        $limit = static::limit($user);

        if ($limit === null) {
            return static::$summaries[$user->id] = null;
        }

        [$start, $end] = static::period($user);
        $used = static::used($user, $start, $end);

        return static::$summaries[$user->id] = [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'pending' => static::pending($user),
            'percent' => $limit > 0 ? (int) min(100, floor($used * 100 / $limit)) : 100,
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * Certificates the account may still generate now, or null for unlimited.
     */
    public static function remaining(User $user): ?int
    {
        return static::summary($user)['remaining'] ?? null;
    }

    /**
     * "Certificates: 88 of 100 used, until 31 Dec 2026."
     */
    public static function label(User $user): ?string
    {
        $summary = static::summary($user);

        if ($summary === null) {
            return null;
        }

        return sprintf(
            'Certificates: %s of %s used, until %s.',
            number_format($summary['used']),
            number_format($summary['limit']),
            SystemSettings::date($summary['end'])
        );
    }

    /**
     * Records a certificate request that cannot be served now. One waiting row
     * per event and participant; a second request returns the first row.
     */
    public static function queue(Event $event, Participant $participant, ?int $templateId, string $source, ?int $requestedBy): PendingCertificate
    {
        $existing = PendingCertificate::waiting()
            ->where('event_id', $event->id)
            ->where('participant_id', $participant->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $row = PendingCertificate::create([
            'user_id' => $event->user_id,
            'event_id' => $event->id,
            'participant_id' => $participant->id,
            'template_id' => $templateId,
            'requested_by' => $requestedBy,
            'source' => $source,
            'status' => PendingCertificate::WAITING,
        ]);

        static::flush($event->user_id ? (int) $event->user_id : null);

        return $row;
    }

    /**
     * An administrator hands the quota of a deleted certificate back, with a
     * reason. Without this a deleted certificate still counts.
     */
    public static function refund(Certificate $certificate, User $admin, string $reason): void
    {
        if ($certificate->quota_refunded_at !== null) {
            return;
        }

        $certificate->disableLogging();

        try {
            $certificate->forceFill([
                'quota_refunded_at' => now(),
                'quota_refunded_by' => $admin->id,
                'quota_refund_reason' => mb_substr(trim($reason), 0, 255),
            ])->save();
        } finally {
            $certificate->enableLogging();
        }

        $event = Event::withTrashed()->find($certificate->event_id);

        PaymentLog::activity('Certificate quota returned by administrator', [
            'certificate_id' => $certificate->id,
            'certificate_number' => $certificate->certificate_number,
            'event_id' => $certificate->event_id,
            'user_id' => $event?->user_id,
            'reason' => mb_substr(trim($reason), 0, 255),
        ], $certificate, $admin);

        static::flush($event?->user_id ? (int) $event->user_id : null);
    }

    /**
     * A restored certificate counts again: the refund is undone.
     */
    public static function undoRefund(Certificate $certificate): void
    {
        if ($certificate->quota_refunded_at === null) {
            return;
        }

        $certificate->disableLogging();

        try {
            $certificate->forceFill([
                'quota_refunded_at' => null,
                'quota_refunded_by' => null,
                'quota_refund_reason' => null,
            ])->save();
        } finally {
            $certificate->enableLogging();
        }

        $event = Event::withTrashed()->find($certificate->event_id);
        static::flush($event?->user_id ? (int) $event->user_id : null);
    }

    /**
     * Writes the per-account override and bonus from User Management. Returns
     * true when something changed.
     */
    public static function assign(User $user, ?int $override, int $bonus, ?User $admin = null): bool
    {
        $bonus = max(0, $bonus);

        // An Organizer under a Sub Administrator has an allocation instead
        // (SubAdminPool::setAllocation), never an override and bonus of its own.
        if (AccountScope::isManaged($user)) {
            return false;
        }

        try {
            if (! $user->hasRole('Organizer') && ! $user->hasRole(AccountScope::SUB_ADMIN)) {
                $override = null;
                $bonus = 0;
            }
        } catch (\Throwable) {
        }

        $old = ['override' => $user->certificate_quota_override, 'bonus' => (int) ($user->certificate_quota_bonus ?? 0)];
        $new = ['override' => $override, 'bonus' => $bonus];

        if ($old === $new) {
            return false;
        }

        $user->disableLogging();

        try {
            $user->forceFill([
                'certificate_quota_override' => $override,
                'certificate_quota_bonus' => $bonus,
            ])->save();
        } finally {
            $user->enableLogging();
        }

        PaymentLog::activity('Certificate quota changed by administrator', [
            'user_id' => $user->id,
            'old' => $old,
            'new' => $new,
        ], $user, $admin);

        static::flush($user->id);

        return true;
    }

    /**
     * Emails the Organizer once per period when 80% of the quota is used, and
     * once more when it is used up, with an in-app notification each time.
     * Nothing is sent to unlimited accounts. Never throws.
     */
    public static function notify(User $user): void
    {
        try {
            static::flush($user->id);
            $summary = static::summary($user);

            if ($summary === null || $summary['limit'] <= 0) {
                return;
            }

            $level = $summary['used'] >= $summary['limit'] ? 100 : ($summary['percent'] >= 80 ? 80 : 0);

            if ($level === 0) {
                return;
            }

            $column = "certificate_quota_{$level}_sent_at";
            $sentAt = $user->{$column};

            if ($sentAt !== null && $sentAt->gte($summary['start'])) {
                return;
            }

            // The in-app notice does not depend on email: once per level and period.
            static::notifyInApp($user, $level, $summary);

            if (! $user->email) {
                return;
            }

            $ok = PaymentMailer::send(
                new CertificateQuotaWarning($user, $level, $summary),
                $user->email,
                "certificate-quota-{$level}:{$user->id}"
            );

            // Not sent (no delivery configuration, SMTP down): the column stays
            // unset so the next generation or the hourly command tries again.
            if (! $ok) {
                return;
            }

            $user->disableLogging();

            try {
                $user->forceFill([$column => now()])->save();
            } finally {
                $user->enableLogging();
            }

            PaymentLog::activity("Certificate quota {$level}% warning sent", [
                'user_id' => $user->id,
                'used' => $summary['used'],
                'limit' => $summary['limit'],
            ], $user, false);
        } catch (\Throwable $e) {
            Log::warning('Certificate quota warning not sent', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The bell notification for a quota level, written once per period.
     *
     * @param  array{limit: int, used: int, remaining: int, pending: int, percent: int, start: Carbon, end: Carbon}  $summary
     */
    private static function notifyInApp(User $user, int $level, array $summary): void
    {
        try {
            $already = Notification::where('user_id', $user->id)
                ->where('type', 'certificate_quota')
                ->where('created_at', '>=', $summary['start'])
                ->get()
                ->contains(fn ($n) => (int) (($n->data['level'] ?? 0)) === $level);

            if ($already) {
                return;
            }

            Notification::create([
                'user_id' => $user->id,
                'type' => 'certificate_quota',
                'title' => $level === 100 ? 'Certificate quota used up' : 'Certificate quota almost used up',
                'message' => sprintf(
                    '%s of %s certificates used for the period ending %s.%s',
                    number_format($summary['used']),
                    number_format($summary['limit']),
                    SystemSettings::date($summary['end']),
                    $summary['pending'] > 0 ? ' '.number_format($summary['pending']).' waiting for quota.' : ''
                ),
                'icon' => $level === 100 ? 'block' : 'warning',
                'url' => route('certificates.index'),
                'data' => ['level' => $level, 'used' => $summary['used'], 'limit' => $summary['limit']],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Certificate quota notification row not written', ['user_id' => $user->id, 'error' => get_class($e)]);
        }
    }
}
