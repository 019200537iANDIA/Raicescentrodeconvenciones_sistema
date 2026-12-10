<?php

namespace Tests\Feature;

use App\Models\EventType;
use App\Models\Package;
use App\Models\PackageService;
use App\Models\Service;
use App\Models\ServiceRate;
use Database\Seeders\RaicesCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaicesCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_seeder_can_run_twice_without_duplicating_catalog_records(): void
    {
        $this->seed(RaicesCatalogSeeder::class);

        $firstCounts = [
            EventType::query()->count(),
            Package::query()->count(),
            Service::query()->count(),
            PackageService::query()->count(),
            ServiceRate::query()->count(),
        ];

        $this->seed(RaicesCatalogSeeder::class);

        $this->assertSame(12, EventType::query()->count());
        $this->assertSame(3, Package::query()->count());
        $this->assertSame($firstCounts, [
            EventType::query()->count(),
            Package::query()->count(),
            Service::query()->count(),
            PackageService::query()->count(),
            ServiceRate::query()->count(),
        ]);
    }
}
