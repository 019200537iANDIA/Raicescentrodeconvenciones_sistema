<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_versions', function (Blueprint $table): void {
            $table->string('event_type_name_snapshot', 160)->nullable();
            $table->date('event_date_snapshot')->nullable();
            $table->string('venue_configuration_name_snapshot', 140)->nullable();
            $table->unsignedSmallInteger('total_attendees_snapshot')->nullable();
            $table->unsignedSmallInteger('adult_count_snapshot')->nullable();
            $table->unsignedSmallInteger('child_count_snapshot')->nullable();
        });

        DB::table('quote_versions')
            ->join('quotes', 'quotes.id', '=', 'quote_versions.quote_id')
            ->leftJoin('event_types', 'event_types.id', '=', 'quotes.event_type_id')
            ->leftJoin('venue_configurations', 'venue_configurations.id', '=', 'quotes.venue_configuration_id')
            ->select([
                'quote_versions.id as version_id',
                'event_types.name as event_type_name',
                'quotes.event_date',
                'venue_configurations.name as venue_configuration_name',
                'quotes.total_attendees',
                'quotes.adult_count',
                'quotes.child_count',
            ])
            ->orderBy('quote_versions.id')
            ->get()
            ->each(function (object $quote): void {
                DB::table('quote_versions')->where('id', $quote->version_id)->update([
                    'event_type_name_snapshot' => $quote->event_type_name,
                    'event_date_snapshot' => $quote->event_date,
                    'venue_configuration_name_snapshot' => $quote->venue_configuration_name,
                    'total_attendees_snapshot' => $quote->total_attendees,
                    'adult_count_snapshot' => $quote->adult_count,
                    'child_count_snapshot' => $quote->child_count,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('quote_versions', function (Blueprint $table): void {
            $table->dropColumn([
                'event_type_name_snapshot',
                'event_date_snapshot',
                'venue_configuration_name_snapshot',
                'total_attendees_snapshot',
                'adult_count_snapshot',
                'child_count_snapshot',
            ]);
        });
    }
};
