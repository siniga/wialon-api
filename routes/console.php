<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Register the Wialon sync command
Artisan::command('wialon:sync {--token=}', function () {
    $token = $this->option('token') ?? env('WIALON_TOKEN');
    
    if (!$token) {
        $this->error('Wialon token required. Use --token=YOUR_TOKEN or set WIALON_TOKEN in .env');
        return 1;
    }

    $this->info('Starting Wialon sync...');

    try {
        $wialonService = new \App\Services\WialonService();
        $geofenceService = new \App\Services\GeofenceService();

        if (!$wialonService->login($token)) {
            $this->error('Failed to authenticate with Wialon');
            return 1;
        }

        $unitsData = $wialonService->getUnits();
        $syncedUnits = 0;

        foreach ($unitsData['items'] as $wialonUnit) {
            \App\Models\Unit::updateOrCreate(
                ['wialon_unit_id' => $wialonUnit['id']],
                [
                    'name' => $wialonUnit['nm'],
                    'latitude' => $wialonUnit['pos']['y'] ?? null,
                    'longitude' => $wialonUnit['pos']['x'] ?? null,
                    'last_position_time' => isset($wialonUnit['pos']['t']) ? 
                        \Carbon\Carbon::createFromTimestamp($wialonUnit['pos']['t']) : null,
                    'unit_details' => $wialonUnit,
                    'is_active' => true
                ]
            );
            $syncedUnits++;
        }

        $geofenceService->updateUnitGeofenceRelationships();
        $this->info("Sync completed successfully. Synced {$syncedUnits} units.");

        return 0;

    } catch (\Exception $e) {
        $this->error('Sync failed: ' . $e->getMessage());
        return 1;
    }
})->purpose('Sync units and geofences from Wialon API');