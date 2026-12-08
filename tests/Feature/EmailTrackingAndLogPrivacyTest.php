<?php

namespace Tests\Feature;

use App\Helpers\EmailHelper;
use App\Http\Controllers\Api\PwaParticipantController;
use App\Http\Controllers\CampaignController;
use App\Models\PwaParticipant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesCertificateVerificationSchema;
use Tests\TestCase;

/**
 * The tracking pixel and click links are shared by campaign e-mails and PWA
 * template e-mails, and the PWA certificate lookup must not write personal data
 * to the log. Fake data only.
 */
class EmailTrackingAndLogPrivacyTest extends TestCase
{
    use CreatesCertificateVerificationSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createVerificationSchema();

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedInteger('opened_count')->default(0);
            $table->unsignedInteger('clicked_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('pwa_email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('pwa_email_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('action');
            $table->unsignedInteger('quantity')->default(1);
            $table->json('meta')->nullable();
            $table->timestamps();
        });
        Schema::table('participants', function (Blueprint $table) {
            $table->string('email')->nullable();
            $table->string('identity_card')->nullable();
        });

        activity()->disableLogging();
    }

    protected function tearDown(): void
    {
        activity()->enableLogging();
        parent::tearDown();
    }

    private function recipient(array $data): string
    {
        return base64_encode(json_encode($data));
    }

    private function open(int $id, array $recipient)
    {
        return app(CampaignController::class)->trackOpen((string) $id, $this->recipient($recipient));
    }

    public function test_an_open_for_a_missing_campaign_is_ignored_without_an_error(): void
    {
        Log::spy();

        $response = $this->open(13, ['email' => 'reader@example.test']);

        $this->assertSame('image/gif', $response->headers->get('Content-Type'));
        $this->assertSame(0, DB::table('pwa_email_logs')->count());
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_an_old_link_to_a_pwa_template_is_now_counted_for_the_template(): void
    {
        DB::table('pwa_email_templates')->insert(['id' => 22, 'name' => 'Welcome']);

        $this->open(22, ['email' => 'reader@example.test']);

        $log = DB::table('pwa_email_logs')->first();
        $this->assertSame(22, (int) $log->template_id);
        $this->assertSame('open', $log->action);
    }

    public function test_a_pwa_link_never_counts_for_a_campaign_with_the_same_id(): void
    {
        DB::table('campaigns')->insert(['id' => 5, 'name' => 'Newsletter']);
        DB::table('pwa_email_templates')->insert(['id' => 5, 'name' => 'Welcome']);

        $this->open(5, ['email' => 'reader@example.test', 'src' => 'pwa']);

        $this->assertSame(0, (int) DB::table('campaigns')->where('id', 5)->value('opened_count'));
        $this->assertSame(1, DB::table('pwa_email_logs')->where('template_id', 5)->count());
    }

    public function test_a_campaign_link_counts_only_for_the_campaign(): void
    {
        DB::table('campaigns')->insert(['id' => 5, 'name' => 'Newsletter']);
        DB::table('pwa_email_templates')->insert(['id' => 5, 'name' => 'Welcome']);

        $this->open(5, ['email' => 'reader@example.test', 'src' => 'campaign']);
        $redirect = app(CampaignController::class)->trackClick('5', $this->recipient(['email' => 'reader@example.test', 'src' => 'campaign']), base64_encode('https://www.example.test/page'));

        $campaign = DB::table('campaigns')->where('id', 5)->first();
        $this->assertSame(1, (int) $campaign->opened_count);
        $this->assertSame(1, (int) $campaign->clicked_count);
        $this->assertSame(0, DB::table('pwa_email_logs')->count());
        $this->assertSame('https://www.example.test/page', $redirect->getTargetUrl());
    }

    public function test_pwa_template_links_carry_their_source(): void
    {
        $html = EmailHelper::appendOpenTrackingPixel('<p>Hi</p>', 9, 'reader@example.test');

        $this->assertMatchesRegularExpression('#/track/open/9/([^"]+)"#', $html);
        preg_match('#/track/open/9/([^"]+)"#', $html, $m);
        $this->assertSame('pwa', json_decode(base64_decode(urldecode($m[1])), true)['src'] ?? null);
    }

    public function test_the_certificate_lookup_keeps_email_and_ic_out_of_the_log(): void
    {
        DB::table('participants')->insert(['id' => 1, 'name' => 'Peserta Contoh', 'email' => 'peserta@example.test', 'identity_card' => '900101-01-0101']);

        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = $message->message.' '.json_encode($message->context);
        });

        $pwa = new PwaParticipant();
        $pwa->forceFill(['id' => 7, 'email' => 'peserta@example.test', 'identity_card' => '900101-01-0101']);
        $request = Request::create('/api/pwa/certificates', 'GET');
        $request->setUserResolver(fn () => $pwa);

        $response = app(PwaParticipantController::class)->getCertificates($request);

        $this->assertTrue($response->getData(true)['success']);
        $all = implode("\n", $logged);
        $this->assertStringNotContainsString('peserta@example.test', $all);
        $this->assertStringNotContainsString('900101', $all);
    }
}
