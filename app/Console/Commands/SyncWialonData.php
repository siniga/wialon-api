<?php

namespace App\Console\Commands;

use App\Services\WialonService;
use App\Services\GeofenceService;
use App\Models\Unit;
use App\Models\Geofence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncWialonData extends Command
{
    protected $signature = 'wialon:sync {--token=}';
    protected $description = 'Sync units and geofences from Wialon API';

    public function handle()
    {
        $token = $this->option('token') ?? env('WIALON_TOKEN');
        
        if (!$token) {
            $this->error('Wialon token required. Use --token=YOUR_TOKEN or set WIALON_TOKEN in .env');
            return 1;
        }

        $this->info('Starting Wialon sync...');

        try {
            $wialonService = new WialonService();
            $geofenceService = new GeofenceService();

            // Login to Wialon
            if (!$wialonService->login($token)) {
                $this->error('Failed to authenticate with Wialon');
                return 1;
            }

            // Sync units
            $this->info('Syncing units...');
            $unitsData = $wialonService->getUnits();
            $syncedUnits = 0;

            foreach ($unitsData['items'] as $wialonUnit) {
                Unit::updateOrCreate(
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

            // Update geofence relationships
            $this->info('Updating geofence relationships...');
            $geofenceService->updateUnitGeofenceRelationships();

            $this->info("Sync completed successfully. Synced {$syncedUnits} units.");
            Log::info('Wialon sync completed', ['synced_units' => $syncedUnits]);

            return 0;

        } catch (\Exception $e) {
            $this->error('Sync failed: ' . $e->getMessage());
            Log::error('Wialon sync failed', ['error' => $e->getMessage()]);
            return 1;
        }
    }
}