<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A certificate counts against its Organizer's quota from the moment it is
 * created, deleted or not. An administrator who deletes a certificate because
 * of a mistake may hand the quota back; that decision and its reason are kept
 * on the row so the count can be audited.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('certificates')) {
            return;
        }

        Schema::table('certificates', function (Blueprint $table) {
            if (! Schema::hasColumn('certificates', 'quota_refunded_at')) {
                $table->dateTime('quota_refunded_at')->nullable()->after('generated_by');
            }
            if (! Schema::hasColumn('certificates', 'quota_refunded_by')) {
                $table->unsignedBigInteger('quota_refunded_by')->nullable()->after('quota_refunded_at');
            }
            if (! Schema::hasColumn('certificates', 'quota_refund_reason')) {
                $table->string('quota_refund_reason', 255)->nullable()->after('quota_refunded_by');
            }
        });
    }

    public function down(): void
    {
        foreach (['quota_refund_reason', 'quota_refunded_by', 'quota_refunded_at'] as $column) {
            if (Schema::hasColumn('certificates', $column)) {
                Schema::table('certificates', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
