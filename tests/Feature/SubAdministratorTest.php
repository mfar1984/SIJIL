<?php

namespace Tests\Feature;

use App\Http\Controllers\UserManagementController;
use App\Models\Event;
use App\Models\Package;
use App\Models\User;
use App\Services\OrganizerGuide;
use App\Services\Payments\CheckoutService;
use App\Support\AccountScope;
use App\Support\CertificateQuota;
use App\Support\PackageAccess;
use App\Support\PackageAssignment;
use App\Support\SubAdminPool;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tcpdf\Fpdi;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\CreatesCertificateVerificationSchema;
use Tests\TestCase;

/**
 * Sub Administrator: the certificate pool, allocations to its Organizers,
 * transfers, the shared period and expiry, who sees whose records, and the
 * personal Organizer guide.
 *
 * Built on the same hand-made SQLite schema as CertificateQuotaTest, plus the
 * Spatie role tables so that role checks work.
 */
class SubAdministratorTest extends TestCase
{
    use CreatesCertificateVerificationSchema;

    private int $packageId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createVerificationSchema();
        $this->createSchema();

        Carbon::setTestNow('2026-12-08 10:00:00');
        CertificateQuota::flush();
        AccountScope::flush();
        PackageAccess::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        activity()->disableLogging();

        foreach (['Administrator', 'Sub Administrator', 'Organizer'] as $role) {
            DB::table('roles')->insert(['name' => $role, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->packageId = DB::table('packages')->insertGetId([
            'code' => 'gov-12m', 'name' => 'Government 1 Year', 'duration_months' => 12, 'certificate_quota' => null,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        activity()->enableLogging();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createSchema(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->string('category')->nullable();
            $table->unsignedInteger('duration_months')->default(12);
            $table->unsignedInteger('certificate_quota')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('status')->nullable();
            $table->string('phone')->nullable();
            $table->string('organization')->nullable();
            $table->unsignedBigInteger('package_id')->nullable();
            $table->dateTime('package_started_at')->nullable();
            $table->dateTime('package_expires_at')->nullable();
            $table->string('package_source', 16)->nullable();
            $table->dateTime('package_reminder_7d_sent_at')->nullable();
            $table->dateTime('package_reminder_1d_sent_at')->nullable();
            $table->dateTime('package_expired_logged_at')->nullable();
            $table->unsignedInteger('certificate_quota_override')->nullable();
            $table->unsignedInteger('certificate_quota_bonus')->default(0);
            $table->dateTime('certificate_quota_80_sent_at')->nullable();
            $table->dateTime('certificate_quota_100_sent_at')->nullable();
            $table->dateTime('password_changed_at')->nullable();
            $table->boolean('password_must_change')->default(false);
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

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
    }

    private function user(string $role, array $attributes = []): User
    {
        static $n = 0;
        $n++;

        $id = DB::table('users')->insertGetId([
            'name' => $role.' '.$n,
            'email' => 'user'.$n.'@example.test',
            'status' => 'active',
            'created_at' => '2026-01-15 09:00:00',
            'updated_at' => '2026-01-15 09:00:00',
        ] + $attributes);

        DB::table('model_has_roles')->insert([
            'role_id' => DB::table('roles')->where('name', $role)->value('id'),
            'model_type' => User::class,
            'model_id' => $id,
        ]);

        return User::query()->findOrFail($id);
    }

    /**
     * A Sub Administrator with a pool, period 1 Nov 2026 to 31 Oct 2027.
     */
    private function subAdmin(int $pool = 100): User
    {
        return $this->user('Sub Administrator', [
            'package_id' => $this->packageId,
            'package_started_at' => '2026-11-01 00:00:00',
            'package_expires_at' => '2027-10-31 23:59:59',
            'certificate_quota_override' => $pool,
        ]);
    }

    private function child(User $subAdmin, int $allocation, array $attributes = []): User
    {
        $child = $this->user('Organizer', ['parent_id' => $subAdmin->id] + $attributes);
        SubAdminPool::syncPackage($child, $subAdmin);
        SubAdminPool::setAllocation($subAdmin, $child, $allocation, null);
        AccountScope::flush();

        return $child->fresh();
    }

    private function event(int $userId): Event
    {
        $id = DB::table('events')->insertGetId(['name' => 'Event', 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return Event::query()->findOrFail($id);
    }

    private function generate(int $userId, int $count, string $at = '2026-12-01 10:00:00'): void
    {
        static $n = 0;
        $event = $this->event($userId);

        for ($i = 0; $i < $count; $i++) {
            $participant = DB::table('participants')->insertGetId(['name' => 'P', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('certificates')->insert([
                'event_id' => $event->id, 'participant_id' => $participant, 'template_id' => 1,
                'certificate_number' => 'SUB-'.(++$n), 'generated_at' => $at, 'generated_by' => 1,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        CertificateQuota::flush();
    }

    private function expectValidation(callable $callback, string $contains): void
    {
        try {
            $callback();
            $this->fail('Expected a validation error containing "'.$contains.'".');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($contains, collect($e->errors())->flatten()->implode(' '));
        }
    }

    public function test_the_sub_admin_keeps_what_it_has_not_allocated(): void
    {
        $sub = $this->subAdmin(100);
        $this->child($sub, 30);
        $this->child($sub, 20);

        CertificateQuota::flush();
        $this->assertSame(100, SubAdminPool::total($sub));
        $this->assertSame(50, SubAdminPool::allocated($sub));
        $this->assertSame(50, CertificateQuota::limit($sub->fresh()));
        $this->assertSame(50, SubAdminPool::available($sub));

        $this->generate($sub->id, 15);
        $this->assertSame(35, SubAdminPool::available($sub->fresh()));
        $this->assertSame(35, CertificateQuota::remaining($sub->fresh()));
    }

    public function test_an_allocation_cannot_exceed_what_is_free_in_the_pool(): void
    {
        $sub = $this->subAdmin(100);
        $child = $this->child($sub, 50);
        $this->generate($sub->id, 40);

        // Free: 100 - 50 allocated - 40 used = 10.
        $this->expectValidation(fn () => SubAdminPool::setAllocation($sub, $child, 61, null), 'Only 10 certificates are free');

        SubAdminPool::setAllocation($sub, $child, 60, null);
        $this->assertSame(60, $child->fresh()->certificate_quota_override);
        $this->assertSame(0, SubAdminPool::available($sub->fresh()));
    }

    public function test_an_allocation_cannot_go_below_what_the_organizer_generated(): void
    {
        $sub = $this->subAdmin(10000);
        $child = $this->child($sub, 10000);
        $this->generate($child->id, 1500);

        $this->expectValidation(fn () => SubAdminPool::setAllocation($sub, $child, 1499, null), 'cannot go below 1,500');

        // 10,000 -> 8,000: 2,000 go back to the pool.
        SubAdminPool::setAllocation($sub, $child, 8000, null);
        $this->assertSame(2000, SubAdminPool::available($sub->fresh()));
        $this->assertSame(6500, CertificateQuota::remaining($child->fresh()));
    }

    public function test_unused_certificates_move_between_organizers_and_the_own_balance(): void
    {
        $sub = $this->subAdmin(10000);
        $a = $this->child($sub, 10000);
        $b = $this->child($sub, 0);
        $this->generate($a->id, 1000);

        SubAdminPool::transfer($sub, $a, $b, 2000, null);
        $this->assertSame(8000, $a->fresh()->certificate_quota_override);
        $this->assertSame(2000, $b->fresh()->certificate_quota_override);

        SubAdminPool::transfer($sub, $b, null, 500, null);
        $this->assertSame(1500, $b->fresh()->certificate_quota_override);
        $this->assertSame(500, SubAdminPool::available($sub->fresh()));

        // A has 7,000 unused; 7,001 is too many and nothing changes.
        $this->expectValidation(fn () => SubAdminPool::transfer($sub, $a, $b, 7001, null), 'cannot go below');
        $this->assertSame(8000, $a->fresh()->certificate_quota_override);
        $this->assertSame(1500, $b->fresh()->certificate_quota_override);
    }

    public function test_an_organizer_runs_on_the_sub_admin_period_and_renews_with_it(): void
    {
        $sub = $this->subAdmin(100);

        // Created on 20 April 2027, still ends 31 October 2027.
        Carbon::setTestNow('2027-04-20 09:00:00');
        $child = $this->child($sub, 40);
        $this->assertSame('2027-10-31', $child->package_expires_at->format('Y-m-d'));
        [$start, $end] = CertificateQuota::period($child);
        $this->assertSame('2026-11-01', $start->format('Y-m-d'));
        $this->assertSame('2027-10-31', $end->format('Y-m-d'));

        $this->generate($child->id, 30, '2027-05-01 10:00:00');
        $this->assertSame(10, CertificateQuota::remaining($child->fresh()));

        // Renewal of the Sub Administrator: everyone gets the new period, the
        // allocation stays, the count starts again.
        Carbon::setTestNow('2027-10-30 09:00:00');
        PackageAssignment::apply($sub->fresh(), Package::find($this->packageId), Carbon::parse('2027-11-01'), Carbon::parse('2028-10-31'));
        Carbon::setTestNow('2027-11-02 09:00:00');
        CertificateQuota::flush();
        AccountScope::flush();

        $child = $child->fresh();
        $this->assertSame('2028-10-31', $child->package_expires_at->format('Y-m-d'));
        $this->assertSame(40, CertificateQuota::limit($child));
        $this->assertSame(40, CertificateQuota::remaining($child));
    }

    public function test_an_organizer_stops_when_its_sub_admin_expires(): void
    {
        $sub = $this->subAdmin(100);
        $child = $this->child($sub, 10);

        $this->assertFalse(PackageAccess::isExpired($child));

        // Even if the Organizer's own copy of the dates were later, the Sub
        // Administrator's expiry decides.
        $child->forceFill(['package_expires_at' => '2030-01-01 00:00:00'])->save();
        Carbon::setTestNow('2027-11-01 09:00:00');
        PackageAccess::flush();

        $this->assertTrue(PackageAccess::isExpired($child->fresh()));
        $this->assertTrue(PackageAccess::ownerExpired($child->id));
        $this->assertStringContainsString('who manages your account', PackageAccess::message($child->fresh()));
    }

    public function test_a_deleted_organizer_keeps_what_it_used_and_returns_the_rest(): void
    {
        $sub = $this->subAdmin(100);
        $child = $this->child($sub, 60);
        $this->generate($child->id, 25);

        $child->delete();
        AccountScope::flush();
        CertificateQuota::flush();

        $this->assertSame(25, SubAdminPool::allocated($sub->fresh()));
        $this->assertSame(75, SubAdminPool::available($sub->fresh()));
    }

    public function test_an_unlimited_sub_admin_may_leave_its_organizers_unlimited(): void
    {
        $sub = $this->user('Sub Administrator');
        $child = $this->child($sub, 0);
        SubAdminPool::setAllocation($sub, $child, null, null);

        $this->assertNull(CertificateQuota::limit($child->fresh()));
        $this->assertNull(SubAdminPool::summary($sub));
    }

    public function test_each_account_sees_only_what_it_should(): void
    {
        $admin = $this->user('Administrator');
        $subA = $this->subAdmin();
        $subB = $this->subAdmin();
        $childA = $this->child($subA, 10);
        $childB = $this->child($subB, 10);
        $loner = $this->user('Organizer');

        $this->assertNull(AccountScope::visibleOwnerIds($admin));
        $this->assertEqualsCanonicalizing([$subA->id, $childA->id], AccountScope::visibleOwnerIds($subA));
        $this->assertSame([$childA->id], AccountScope::visibleOwnerIds($childA));
        $this->assertSame([$loner->id], AccountScope::visibleOwnerIds($loner));

        $this->assertTrue(AccountScope::canView($subA, $childA->id));
        $this->assertFalse(AccountScope::canView($subA, $childB->id));
        $this->assertFalse(AccountScope::canManage($subA, $childA->id), 'A Sub Admin only views its Organizers\' records.');
        $this->assertTrue(AccountScope::canManage($childA, $childA->id));

        $this->assertTrue(AccountScope::canManageUser($subA, $childA));
        $this->assertFalse(AccountScope::canManageUser($subA, $childB));
        $this->assertFalse(AccountScope::canManageUser($subA, $loner));
        $this->assertFalse(AccountScope::canManageUser($childA, $childA));
        $this->assertTrue(AccountScope::canManageUser($admin, $childB));

        $events = AccountScope::scope(Event::query(), $subA);
        $this->event($childA->id);
        $this->event($childB->id);
        $this->assertSame([$childA->id], $events->pluck('user_id')->unique()->values()->all());
    }

    public function test_an_organizer_under_a_sub_admin_cannot_buy_or_be_given_its_own_package(): void
    {
        $sub = $this->subAdmin();
        $child = $this->child($sub, 10);

        $this->assertSame(['protected', 'managed'], array_slice(array_values(CheckoutService::classifyUser($child->fresh())), 0, 2));

        $this->assertNull(PackageAssignment::apply($child->fresh(), Package::find($this->packageId), Carbon::parse('2026-12-01'), Carbon::parse('2030-12-01')));
        $this->assertSame('2027-10-31', $child->fresh()->package_expires_at->format('Y-m-d'));
        $this->assertFalse(CertificateQuota::assign($child->fresh(), 500, 0));
    }

    public function test_a_new_password_clears_the_temporary_password_flag(): void
    {
        $user = $this->user('Organizer');
        $user->forceFill(['password' => 'Temp-1234-Abcd', 'password_must_change' => true])->save();
        $this->assertTrue($user->fresh()->password_must_change);

        $user = $user->fresh();
        $user->password = 'Mine-5678-Wxyz';
        $user->save();
        $this->assertFalse($user->fresh()->password_must_change);
    }

    public function test_a_second_temporary_password_keeps_the_flag(): void
    {
        $user = $this->user('Organizer');

        UserManagementController::setTemporaryPassword($user, 'Abcd-Efg2-Hjk3');
        $this->assertTrue($user->fresh()->password_must_change);

        // Already flagged: resetting again must not clear it.
        UserManagementController::setTemporaryPassword($user->fresh(), 'Wxyz-Mnp4-Qrs5');
        $this->assertTrue($user->fresh()->password_must_change);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Wxyz-Mnp4-Qrs5', $user->fresh()->password));
    }

    public function test_the_temporary_password_meets_the_password_policy(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $password = UserManagementController::temporaryPassword();
            $validator = validator(['p' => $password], ['p' => [\App\Support\SecurityPolicy::passwordRule()->mixedCase()->numbers()->symbols()]]);

            $this->assertFalse($validator->fails(), $password.' fails the policy');
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9-]+$/', $password);
        }
    }

    public function test_the_personal_guide_puts_two_account_pages_before_the_manual(): void
    {
        $sub = $this->subAdmin(10000);
        $child = $this->child($sub, 2500, ['name' => 'Penganjur Ujian']);

        $pdf = OrganizerGuide::build($child->fresh(), 'Abcd-Efg2-Hjk3');

        $this->assertStringStartsWith('%PDF', $pdf);

        $manualPages = OrganizerGuide::manualPath()
            ? (new Fpdi())->setSourceFile(OrganizerGuide::manualPath())
            : 0;
        $pages = (new Fpdi())->setSourceFile(StreamReader::createByString($pdf));

        $this->assertSame($manualPages + 2, $pages);
    }
}
