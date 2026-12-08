<?php

namespace App\Console\Commands;

use App\Models\PendingCertificate;
use App\Models\User;
use App\Services\PendingCertificateReleaser;
use App\Support\CertificateQuota;
use Illuminate\Console\Command;

/**
 * Issues certificates waiting for quota wherever the quota now allows it, and
 * sends the 80% / 100% quota warnings that are due.
 *
 * The web hooks (package change, renewal, bonus, refund) already release a
 * small batch at once; this hourly run finishes large backlogs and covers the
 * cases no request triggers, such as the anniversary reset of a Permanent
 * account's rolling year.
 */
class ReleasePendingCertificates extends Command
{
    protected $signature = 'certificates:release-pending
        {--limit=200 : Most certificates to issue per account in one run}
        {--dry-run : Report what would be issued without generating anything}';

    protected $description = 'Issue certificates that were waiting for quota and send due quota warnings';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));
        $ownerIds = PendingCertificate::waiting()->distinct()->pluck('user_id');
        $issued = 0;

        foreach ($ownerIds as $ownerId) {
            $owner = User::withTrashed()->with('package')->find($ownerId);

            if (! $owner || $owner->trashed()) {
                continue;
            }

            $remaining = CertificateQuota::remaining($owner);
            $waiting = CertificateQuota::pending($owner);
            $can = $remaining === null ? $waiting : min($waiting, $remaining);

            if ($can <= 0) {
                continue;
            }

            if ($dry) {
                $this->line("[dry-run] user #{$owner->id}: {$can} of {$waiting} waiting would be issued");
                $issued += $can;

                continue;
            }

            $result = app(PendingCertificateReleaser::class)->release($owner, 'scheduled', $limit);
            $this->line("user #{$owner->id}: issued {$result['issued']}, failed {$result['failed']}, still waiting {$result['waiting']}");
            $issued += $result['issued'];
        }

        if (! $dry) {
            $limited = User::query()
                ->where(fn ($q) => $q->whereNotNull('certificate_quota_override')
                    ->orWhereHas('package', fn ($p) => $p->whereNotNull('certificate_quota')))
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active'))
                ->get();

            foreach ($limited as $user) {
                CertificateQuota::notify($user);
            }
        }

        $this->info(($dry ? '[dry-run] ' : '')."Pending certificates: {$issued} ".($dry ? 'would be issued' : 'issued').'.');

        return self::SUCCESS;
    }
}
