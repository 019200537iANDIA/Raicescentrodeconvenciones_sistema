<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::create('package_services_rebuilt', function (Blueprint $table) {
                $table->id();
                $table->foreignId('package_id')->constrained()->cascadeOnDelete();
                $table->foreignId('service_id')->constrained()->restrictOnDelete();
                $table->decimal('default_quantity', 10, 2)->default(1);
                $table->string('notes', 500)->nullable();
                $table->unique(['package_id', 'service_id']);
            });

            DB::table('package_services_rebuilt')->insertUsing(
                ['package_id', 'service_id', 'default_quantity', 'notes'],
                DB::table('package_services')->select([
                    'package_id',
                    'service_id',
                    'default_quantity',
                    'notes',
                ]),
            );

            Schema::drop('package_services');
            Schema::rename('package_services_rebuilt', 'package_services');

            return;
        }

        Schema::table('package_services', function (Blueprint $table) {
            $table->dropForeign(['package_id']);
            $table->dropForeign(['service_id']);
            $table->dropPrimary();
            $table->id()->first();
            $table->unique(['package_id', 'service_id']);
            $table->foreign('package_id')->references('id')->on('packages')->cascadeOnDelete();
            $table->foreign('service_id')->references('id')->on('services')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::create('package_services_rebuilt', function (Blueprint $table) {
                $table->foreignId('package_id')->constrained()->cascadeOnDelete();
                $table->foreignId('service_id')->constrained()->restrictOnDelete();
                $table->decimal('default_quantity', 10, 2)->default(1);
                $table->string('notes', 500)->nullable();
                $table->primary(['package_id', 'service_id']);
            });

            DB::table('package_services_rebuilt')->insertUsing(
                ['package_id', 'service_id', 'default_quantity', 'notes'],
                DB::table('package_services')->select([
                    'package_id',
                    'service_id',
                    'default_quantity',
                    'notes',
                ]),
            );

            Schema::drop('package_services');
            Schema::rename('package_services_rebuilt', 'package_services');

            return;
        }

        Schema::table('package_services', function (Blueprint $table) {
            $table->dropForeign(['package_id']);
            $table->dropForeign(['service_id']);
            $table->dropUnique(['package_id', 'service_id']);
            $table->dropColumn('id');
            $table->primary(['package_id', 'service_id']);
            $table->foreign('package_id')->references('id')->on('packages')->cascadeOnDelete();
            $table->foreign('service_id')->references('id')->on('services')->restrictOnDelete();
        });
    }
};
