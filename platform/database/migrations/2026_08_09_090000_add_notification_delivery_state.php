<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('notification_digest_sent_at')->nullable()->after('notification_preferences');
        });

        Schema::table('canvas_reminders', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable()->after('id');
            $table->timestamp('cancelled_at')->nullable()->after('sent_at');
        });

        DB::table('canvas_reminders')
            ->orderBy('id')
            ->eachById(function (object $reminder): void {
                DB::table('canvas_reminders')
                    ->where('id', $reminder->id)
                    ->update(['public_id' => (string) Str::ulid()]);
            });

        Schema::table('canvas_reminders', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable(false)->change();
            $table->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('canvas_reminders', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropColumn('public_id');
            $table->dropColumn('cancelled_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('notification_digest_sent_at');
        });
    }
};
