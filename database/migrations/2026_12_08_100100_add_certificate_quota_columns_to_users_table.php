<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-account certificate quota columns.
 *
 * certificate_quota_override replaces the package's quota for one account
 * (NULL = use the package). certificate_quota_bonus is added on top, for
 * top-ups and goodwill. The two *_sent_at columns record when the 80% and 100%
 * quota warnings went out; a value older than the current quota period counts
 * as not sent. Every column is nullable or zero, so no existing account is
 * limited by this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $previous = Schema::hasColumn('users', 'package_expired_logged_at') ? 'package_expired_logged_at' : null;

        $columns = [
            'certificate_quota_override' => fn (Blueprint $t) => $t->unsignedInteger('certificate_quota_override')->nullable(),
            'certificate_quota_bonus' => fn (Blueprint $t) => $t->unsignedInteger('certificate_quota_bonus')->default(0),
            'certificate_quota_80_sent_at' => fn (Blueprint $t) => $t->dateTime('certificate_quota_80_sent_at')->nullable(),
            'certificate_quota_100_sent_at' => fn (Blueprint $t) => $t->dateTime('certificate_quota_100_sent_at')->nullable(),
        ];

        foreach ($columns as $column => $define) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', function (Blueprint $table) use ($column, $define, $previous) {
                    $definition = $define($table);

                    if ($previous) {
                        $definition->after($previous);
                    }
                });
            }

            $previous = $column;
        }
    }

    public function down(): void
    {
        foreach ([
            'certificate_quota_override', 'certificate_quota_bonus',
            'certificate_quota_80_sent_at', 'certificate_quota_100_sent_at',
        ] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
