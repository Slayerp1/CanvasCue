<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Only me" canvases: visible only to their owner and workspace owners/admins. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canvases', function (Blueprint $table): void {
            $table->boolean('is_private')->default(false)->after('guest_commenting_enabled');
            $table->index(['workspace_id', 'is_private']);
        });
    }

    public function down(): void
    {
        Schema::table('canvases', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'is_private']);
            $table->dropColumn('is_private');
        });
    }
};
