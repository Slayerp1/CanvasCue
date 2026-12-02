<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second, rotating link per invitation for reminder and nudge emails. The original invitation link
 * keeps working; each reminder replaces only the previous reminder link. Only the hash is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canvas_invitations', function (Blueprint $table): void {
            $table->string('reminder_token_hash', 64)->nullable()->unique()->after('token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('canvas_invitations', function (Blueprint $table): void {
            $table->dropUnique(['reminder_token_hash']);
            $table->dropColumn('reminder_token_hash');
        });
    }
};
