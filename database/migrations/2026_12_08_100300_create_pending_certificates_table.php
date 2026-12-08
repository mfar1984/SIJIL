<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificates that were requested while the Organizer's quota was used up.
 *
 * Nothing is generated and nothing is emailed for these rows: they only record
 * who is waiting. When the quota grows (a renewal, an upgrade, a bonus, a
 * refund) the oldest waiting rows are issued through CertificateIssuer, which
 * also delivers them, and the row is marked issued with the certificate id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pending_certificates')) {
            return;
        }

        Schema::create('pending_certificates', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('template_id')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('source', 16)->default('bulk');
            $table->string('status', 16)->default('waiting')->index();
            $table->unsignedBigInteger('certificate_id')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['event_id', 'participant_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_certificates');
    }
};
