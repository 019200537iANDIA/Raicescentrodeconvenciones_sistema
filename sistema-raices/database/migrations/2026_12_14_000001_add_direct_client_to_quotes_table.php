<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->foreignId('client_id')->nullable()->after('inquiry_id')->constrained('clients')->restrictOnDelete();
        });

        DB::table('quotes')->whereNull('client_id')->orderBy('id')->chunkById(200, function ($quotes): void {
            $clientIds = DB::table('inquiries')
                ->whereIn('id', $quotes->pluck('inquiry_id')->filter())
                ->pluck('client_id', 'id');

            foreach ($quotes as $quote) {
                if (isset($clientIds[$quote->inquiry_id])) {
                    DB::table('quotes')->where('id', $quote->id)->update(['client_id' => $clientIds[$quote->inquiry_id]]);
                }
            }
        });

        Schema::table('quotes', function (Blueprint $table): void {
            $table->foreignId('inquiry_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('client_id');
        });

        if (! DB::table('quotes')->whereNull('inquiry_id')->exists()) {
            Schema::table('quotes', function (Blueprint $table): void {
                $table->foreignId('inquiry_id')->nullable(false)->change();
            });
        }
    }
};
