<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional name for a review round, e.g. "Homepage redesign". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canvas_versions', function (Blueprint $table): void {
            $table->string('name', 120)->nullable()->after('version_number');
        });
    }

    public function down(): void
    {
        Schema::table('canvas_versions', function (Blueprint $table): void {
            $table->dropColumn('name');
        });
    }
};
