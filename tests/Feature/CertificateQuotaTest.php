<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PendingCertificate;
use App\Models\User;
use App\Services\CertificateIssuer;
use App\Services\PendingCertificateReleaser;
use App\Support\CertificateQuota;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesCertificateVerificationSchema;
use Tests\TestCase;

/**
 * The certificate quota rules: where the limit comes from, which certificates
 * count, what happens when the quota is used up and how waiting certificates
 * are released.
 *
 * The real migrations are MySQL-only, so the few tables these rules touch are
 * built by hand on in-memory SQLite (see CreatesCertificateVerificationSchema).
 * No roles tables exist here, so every account behaves as an Organizer.
 */
class CertificateQuotaTest extends TestCase
{
    use CreatesCertificateVerificationSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createVerificationSchema();
        $this->createQuotaSchema();

        Carbon::setTestNow('2026-12-08 10:00:00');
        CertificateQuota::flush();

        // No activity_log table in this schema; model saves must not try to write one.
        activity()->disableLogging();
    }

    protected function tearDown(): void
    {
        activity()->enableLogging();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createQuotaSchema(): void
    {
        $this->assertInMemorySqliteConnection();

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->unsignedInteger('certificate_quota')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('package_id')->nullable();
            $table->dateTime('package_started_at')->nullable();
            $table->dateTime('package_expires_at')->nullable();
            $table->unsignedInteger('certificate_quota_override')->nullable();
            $table->unsignedInteger('certificate_quota_bonus')->default(0);
            $table->dateTime('certificate_quota_80_sent_at')->nullable();
            $table->dateTime('certificate_quota_100_sent_at')->nullable();
        });

        Schema::table('certificates', function (Blueprint $table) {
            $table->dateTime('quota_refunded_at')->nullable();
            $table->unsignedBigInteger('quota_refunded_by')->nullable();
            $table->string('quota_refund_reason')->nullable();
        });

        Schema::create('pending_certificates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('template_id')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('source', 16)->default('bulk');
            $table->string('status', 16)->default('waiting');
            $table->unsignedBigInteger('certificate_id')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });
    }

    private function organizer(array $attributes = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Organizer',
            'email' => 'organizer@example.test',
            'created_at' => '2026-01-15 09:00:00',
            'updated_at' => '2026-01-15 09:00:00',
        ] + $attributes);

        return User::query()->findOrFail($id);
    }

    private function package(?int $quota): int
    {
        return DB::table('packages')->insertGetId([
            'code' => 'normal-12m', 'name' => 'Normal 1 Year', 'certificate_quota' => $quota,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function event(int $userId): Event
    {
        $id = DB::table('events')->insertGetId([
            'name' => 'Event', 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Event::query()->findOrFail($id);
    }

    private function participant(string $name = 'Participant'): Participant
    {
        $id = DB::table('participants')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return Participant::query()->findOrFail($id);
    }

    private function certificate(int $eventId, int $participantId, string $generatedAt, array $extra = []): int
    {
        static $n = 100;

        return DB::table('certificates')->insertGetId([
            'event_id' => $eventId,
            'participant_id' => $participantId,
            'template_id' => 1,
            'certificate_number' => 'CERT-TEST-'.(++$n),
            'generated_at' => $generatedAt,
            'generated_by' => 1,
            'created_at' => $generatedAt,
            'updated_at' => $generatedAt,
        ] + $extra);
    }

    public function test_an_account_without_a_quota_is_unlimited(): void
    {
        $user = $this->organizer(['package_id' => $this->package(null)]);

        $this->assertNull(CertificateQuota::limit($user));
        $this->assertNull(CertificateQuota::summary($user));
        $this->assertNull(CertificateQuota::remaining($user));
    }

    public function test_the_limit_is_the_package_quota_plus_the_bonus_unless_overridden(): void
    {
        $user = $this->organizer(['package_id' => $this->package(100), 'certificate_quota_bonus' => 20]);
        $this->assertSame(120, CertificateQuota::limit($user));

        $user->forceFill(['certificate_quota_override' => 5])->save();
        CertificateQuota::flush();
        $this->assertSame(25, CertificateQuota::limit($user->fresh()));
    }

    public function test_the_period_is_the_package_period_when_the_account_has_one(): void
    {
        $user = $this->organizer([
            'package_id' => $this->package(10),
            'package_started_at' => '2026-06-01 00:00:00',
            'package_expires_at' => '2027-05-31 23:59:59',
        ]);

        [$start, $end] = CertificateQuota::period($user);

        $this->assertSame('2026-06-01 00:00:00', $start->toDateTimeString());
        $this->assertSame('2027-05-31 23:59:59', $end->toDateTimeString());
    }

    public function test_a_permanent_account_uses_a_rolling_year_from_its_creation_date(): void
    {
        $user = $this->organizer(['certificate_quota_override' => 10]);

        [$start, $end] = CertificateQuota::period($user);

        // Created 15 Jan 2026, today 8 Dec 2026: still the first year.
        $this->assertSame('2026-01-15 09:00:00', $start->toDateTimeString());
        $this->assertSame('2027-01-15 08:59:59', $end->toDateTimeString());

        Carbon::setTestNow('2027-03-01 10:00:00');
        [$start, $end] = CertificateQuota::period($user);
        $this->assertSame('2027-01-15 09:00:00', $start->toDateTimeString());
        $this->assertSame('2028-01-15 08:59:59', $end->toDateTimeString());
    }

    public function test_used_counts_deleted_certificates_but_not_refunded_ones_or_other_periods(): void
    {
        $user = $this->organizer([
            'package_id' => $this->package(10),
            'package_started_at' => '2026-06-01 00:00:00',
            'package_expires_at' => '2027-05-31 23:59:59',
        ]);
        $event = $this->event($user->id);
        $other = $this->organizer(['email' => 'other@example.test']);
        $otherEvent = $this->event($other->id);

        $this->certificate($event->id, 1, '2026-07-01 10:00:00');
        $this->certificate($event->id, 2, '2026-07-02 10:00:00', ['deleted_at' => '2026-07-03 10:00:00']);
        $this->certificate($event->id, 3, '2026-07-03 10:00:00', ['quota_refunded_at' => '2026-07-04 10:00:00']);
        $this->certificate($event->id, 4, '2026-05-31 10:00:00'); // before the period
        $this->certificate($otherEvent->id, 5, '2026-07-01 10:00:00'); // someone else's

        $this->assertSame(2, CertificateQuota::used($user));

        $summary = CertificateQuota::summary($user);
        $this->assertSame(10, $summary['limit']);
        $this->assertSame(8, $summary['remaining']);
        $this->assertSame(20, $summary['percent']);
    }

    public function test_refund_and_undo_refund_change_the_count(): void
    {
        $user = $this->organizer(['certificate_quota_override' => 5]);
        $event = $this->event($user->id);
        $id = $this->certificate($event->id, 1, '2026-07-01 10:00:00');
        $certificate = Certificate::withTrashed()->findOrFail($id);
        $admin = $this->organizer(['email' => 'admin@example.test']);

        $this->assertSame(1, CertificateQuota::used($user));

        CertificateQuota::refund($certificate, $admin, 'Wrong participant name');
        $this->assertSame(0, CertificateQuota::used($user));
        $this->assertSame('Wrong participant name', $certificate->fresh()->quota_refund_reason);

        CertificateQuota::undoRefund($certificate->fresh());
        $this->assertSame(1, CertificateQuota::used($user));
    }

    public function test_queue_keeps_one_waiting_row_per_event_and_participant(): void
    {
        $user = $this->organizer(['certificate_quota_override' => 1]);
        $event = $this->event($user->id);
        $participant = $this->participant();

        $first = CertificateQuota::queue($event, $participant, 7, PendingCertificate::SOURCE_BULK, $user->id);
        $second = CertificateQuota::queue($event, $participant, 7, PendingCertificate::SOURCE_AUTO, null);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, CertificateQuota::pending($user));
        $this->assertSame(1, CertificateQuota::summary($user)['pending']);
    }

    public function test_the_issuer_queues_instead_of_issuing_when_the_quota_is_used_up(): void
    {
        $user = $this->organizer(['certificate_quota_override' => 1]);
        $event = $this->event($user->id);
        $participant = $this->participant();
        $this->certificate($event->id, 99, '2026-07-01 10:00:00');

        // A template must resolve for the quota check to be reached.
        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('certificate_templates')->insert(['id' => 1, 'name' => 'T', 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        Schema::table('events', fn (Blueprint $t) => $t->unsignedBigInteger('certificate_template_id')->nullable());

        [$ok, $message] = app(CertificateIssuer::class)->issueFor($event->fresh(), $participant);

        $this->assertFalse($ok);
        $this->assertSame(CertificateQuota::WAITING_MESSAGE, $message);
        $this->assertSame(1, PendingCertificate::waiting()->where('participant_id', $participant->id)->count());
        $this->assertSame(1, Certificate::withTrashed()->count(), 'nothing was generated');
    }

    public function test_the_releaser_issues_waiting_certificates_only_as_far_as_the_quota_allows(): void
    {
        $user = $this->organizer(['certificate_quota_override' => 3]);
        $event = $this->event($user->id);
        $this->certificate($event->id, 50, '2026-07-01 10:00:00');
        $this->certificate($event->id, 51, '2026-07-01 10:00:00');
        $a = $this->participant('A');
        $b = $this->participant('B');
        CertificateQuota::queue($event, $a, null, PendingCertificate::SOURCE_BULK, $user->id);
        CertificateQuota::queue($event, $b, null, PendingCertificate::SOURCE_BULK, $user->id);

        // A stand-in issuer: records the certificate without rendering a PDF.
        $fake = new class extends CertificateIssuer {
            public int $calls = 0;

            public function issueFor(Event $event, Participant $participant, array $options = []): array
            {
                $this->calls++;
                DB::table('certificates')->insert([
                    'event_id' => $event->id, 'participant_id' => $participant->id, 'template_id' => 1,
                    'certificate_number' => 'CERT-FAKE-'.$participant->id, 'generated_at' => now(),
                    'generated_by' => $event->user_id, 'created_at' => now(), 'updated_at' => now(),
                ]);

                return [true, 'issued'];
            }
        };
        app()->instance(CertificateIssuer::class, $fake);

        $result = app(PendingCertificateReleaser::class)->release($user, 'test');

        $this->assertSame(1, $fake->calls);
        $this->assertSame(['issued' => 1, 'failed' => 0, 'waiting' => 1], $result);
        $this->assertSame(PendingCertificate::ISSUED, PendingCertificate::where('participant_id', $a->id)->value('status'));
        $this->assertSame(PendingCertificate::WAITING, PendingCertificate::where('participant_id', $b->id)->value('status'));
        $this->assertSame(0, CertificateQuota::remaining($user->fresh()));

        // More quota: the second one goes out.
        $user->forceFill(['certificate_quota_bonus' => 1])->save();
        CertificateQuota::flush();
        $result = app(PendingCertificateReleaser::class)->release($user->fresh(), 'test');
        $this->assertSame(['issued' => 1, 'failed' => 0, 'waiting' => 0], $result);
    }
}
