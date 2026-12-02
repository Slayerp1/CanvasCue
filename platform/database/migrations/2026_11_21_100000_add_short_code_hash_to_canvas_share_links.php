<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Short canvas links (/l/{code}). Like the long guest token, only a SHA-256 hash of the code is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canvas_share_links', function (Blueprint $table): void {
            $table->string('short_code_hash', 64)->nullable()->unique()->after('token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('canvas_share_links', function (Blueprint $table): void {
            $table->dropUnique(['short_code_hash']);
            $table->dropColumn('short_code_hash');
        });
    }
};
