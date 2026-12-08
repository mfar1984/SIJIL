<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificate quota per package.
 *
 * certificate_quota is the number of certificates an Organizer holding the
 * package may generate during the package period. NULL means unlimited, which
 * is what every existing package gets, so nothing changes for anyone until an
 * administrator fills the field in Payments › Packages.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('packages') || Schema::hasColumn('packages', 'certificate_quota')) {
            return;
        }

        Schema::table('packages', function (Blueprint $table) {
            $table->unsignedInteger('certificate_quota')->nullable()->after('price_cents');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('packages', 'certificate_quota')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->dropColumn('certificate_quota');
            });
        }
    }
};
