<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quote_versions', function (Blueprint $table): void {
            $table->string('legacy_quote_number', 40)->nullable()->after('quote_id');
            $table->char('legacy_source_hash', 64)->nullable()->unique()->after('legacy_quote_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quote_versions', function (Blueprint $table): void {
            $table->dropUnique(['legacy_source_hash']);
            $table->dropColumn(['legacy_source_hash', 'legacy_quote_number']);
        });
    }
};
