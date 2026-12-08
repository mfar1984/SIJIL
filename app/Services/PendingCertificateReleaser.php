<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PendingCertificate;
use App\Models\User;
use App\Support\CertificateQuota;
use App\Support\PackageAccess;
use App\Support\PaymentLog;
use Illuminate\Support\Facades\Log;

/**
 * Issues certificates that were waiting for quota, oldest first, for as long
 * as the Organizer's quota allows.
 *
 * Called when the quota grows: a package assigned, extended or renewed, an
 * override or bonus set, a quota returned on delete. Each certificate is a PDF
 * render plus delivery, so a web request releases a bounded batch and the
 * hourly certificates:release-pending command finishes the rest.
 */
class PendingCertificateReleaser
{
    public const WEB_BATCH = 25;

    /**
     * @return array{issued: int, failed: int, waiting: int}
     */
    public function release(User $owner, string $trigger, ?int $limit = null): array
    {
        $issued = 0;
        $failed = 0;

        $rows = PendingCertificate::waiting()
            ->where('user_id', $owner->id)
            ->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit($limit))
            ->get();

        foreach ($rows as $row) {
            CertificateQuota::flush($owner->id);
            $remaining = CertificateQuota::remaining($owner->fresh(['package']));

            if ($remaining !== null && $remaining <= 0) {
                break;
            }

            $event = Event::withTrashed()->find($row->event_id);
            $participant = Participant::withTrashed()->find($row->participant_id);

            if (! $event || ! $participant) {
                $row->update([
                    'status' => PendingCertificate::CANCELLED,
                    'cancelled_at' => now(),
                    'cancel_reason' => 'Event or participant no longer exists.',
                ]);

                continue;
            }

            // Left waiting: they may be restored from the Recycle Bin.
            if ($event->trashed() || $participant->trashed()) {
                continue;
            }

            if (PackageAccess::eventSuspended($event)) {
                break;
            }

            $existing = Certificate::where('event_id', $event->id)
                ->where('participant_id', $participant->id)
                ->first();

            if ($existing) {
                $row->update([
                    'status' => PendingCertificate::ISSUED,
                    'certificate_id' => $existing->id,
                    'issued_at' => now(),
                ]);

                continue;
            }

            try {
                [$ok, $message] = app(CertificateIssuer::class)->issueFor($event, $participant, [
                    'template_id' => $row->template_id,
                    'pending' => $row,
                ]);
            } catch (\Throwable $e) {
                $ok = false;
                $message = $e->getMessage();
            }

            if ($ok) {
                $certificate = Certificate::where('event_id', $event->id)
                    ->where('participant_id', $participant->id)
                    ->latest('id')
                    ->first();

                $row->update([
                    'status' => PendingCertificate::ISSUED,
                    'certificate_id' => $certificate?->id,
                    'issued_at' => now(),
                ]);

                $issued++;
            } else {
                $failed++;
                Log::warning('Pending certificate not issued', [
                    'pending_id' => $row->id,
                    'event_id' => $event->id,
                    'participant_id' => $participant->id,
                    'message' => $message,
                ]);
            }
        }

        CertificateQuota::flush($owner->id);
        $waiting = CertificateQuota::pending($owner);

        if ($issued > 0 || $failed > 0) {
            PaymentLog::activity('Pending certificates released', [
                'user_id' => $owner->id,
                'trigger' => $trigger,
                'issued' => $issued,
                'failed' => $failed,
                'still_waiting' => $waiting,
            ], $owner, false);
        }

        return ['issued' => $issued, 'failed' => $failed, 'waiting' => $waiting];
    }

    /**
     * The bounded release used inside a web request. Never throws.
     *
     * @return array{issued: int, failed: int, waiting: int}
     */
    public static function afterQuotaIncrease(User $owner, string $trigger): array
    {
        try {
            return app(static::class)->release($owner, $trigger, self::WEB_BATCH);
        } catch (\Throwable $e) {
            Log::error('Pending certificate release failed', ['user_id' => $owner->id, 'error' => $e->getMessage()]);

            return ['issued' => 0, 'failed' => 0, 'waiting' => CertificateQuota::pending($owner)];
        }
    }
}
