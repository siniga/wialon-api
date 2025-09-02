<?php

namespace App\Services;

use App\Models\Geofence;
use App\Models\Unit;
use App\Models\GeofenceEvent;
use App\Services\WialonService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GeofenceService
{
    /**
     * Check if a point is inside a polygon using ray casting algorithm
     */
    public function isPointInPolygon($point, $polygon)
    {
        $lat = $point[0];
        $lng = $point[1];
        $vertices = count($polygon);
        $inside = false;

        for ($i = 0, $j = $vertices - 1; $i < $vertices; $j = $i++) {
            $xi = $polygon[$i][0];
            $yi = $polygon[$i][1];
            $xj = $polygon[$j][0];
            $yj = $polygon[$j][1];

            if ((($yi > $lng) != ($yj > $lng)) &&
                ($lat < ($xj - $xi) * ($lng - $yi) / ($yj - $yi) + $xi)
            ) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    /**
     * Update geofence-unit relationships and detect entry/exit events
     */
    public function updateUnitGeofenceRelationships()
    {
        $targetGeofenceNames = [
            'Fantuzzi - Kilimo',
            'Fantuzzi Three',
            'Fantuzzi - Kioo',
            'Port - Bandarini',
            'Port Parking',
            'Buza-Oympic Petrol Station',
            'GSM - Nelson Mandela'
        ];

        $units = Unit::where('is_active', true)
            ->whereNotNull(['latitude', 'longitude'])
            ->with(['geofences' => function ($query) use ($targetGeofenceNames) {
                $query->whereIn('name', $targetGeofenceNames);
            }])
            ->get();

        // Only process the specific geofences you want
        $geofences = Geofence::where('is_active', true)
            ->whereIn('name', $targetGeofenceNames)
            ->get();



        Log::info('Processing geofences', [
            'total_units' => $units->count(),
            'target_geofences' => $geofences->pluck('name')->toArray()
        ]);


        foreach ($units as $unit) {
            $unitPoint = [$unit->latitude, $unit->longitude];
            $currentGeofenceIds = $unit->geofences->pluck('id')->toArray();
            $newGeofenceIds = [];

            // Check each target geofence
            foreach ($geofences as $geofence) {
                if ($this->isPointInPolygon($unitPoint, $geofence->coordinates)) {
                    $newGeofenceIds[] = $geofence->id;

                    // Check if this is a new entry
                    if (!in_array($geofence->id, $currentGeofenceIds)) {
                        $this->logGeofenceEvent($unit, $geofence->id, 'entered');
                        Log::info('Unit entered target geofence', [
                            'unit' => $unit->name,
                            'geofence' => $geofence->name
                        ]);
                    }
                }
            }

            // Check for exits (only from target geofences)
            $exitedGeofenceIds = array_diff($currentGeofenceIds, $newGeofenceIds);
            foreach ($exitedGeofenceIds as $geofenceId) {
                $geofenceName = $geofences->where('id', $geofenceId)->first()?->name ?? 'Unknown';
                $this->logGeofenceEvent($unit, $geofenceId, 'exited');
                Log::info('Unit exited target geofence', [
                    'unit' => $unit->name,
                    'geofence' => $geofenceName
                ]);
            }

            // Update relationships - preserve existing timestamps
            $this->updateUnitGeofenceRelationship($unit, $newGeofenceIds, $currentGeofenceIds);
        }

        Log::info('Geofence relationship update completed', [
            'processed_units' => $units->count(),
            'target_geofences_count' => $geofences->count()
        ]);
    }

    /**
     * Update a single unit's geofence relationships with Wialon historical data
     */
    private function updateUnitGeofenceRelationship($unit, $newGeofenceIds, $currentGeofenceIds)
    {
        Log::info('Updating relationships for unit', [
            'unit' => $unit->name,
            'current_geofences' => count($currentGeofenceIds),
            'new_geofences' => count($newGeofenceIds)
        ]);

        // Only attach new geofences
        $geofencesToAttach = array_diff($newGeofenceIds, $currentGeofenceIds);

        foreach ($geofencesToAttach as $geofenceId) {
            $geofence = Geofence::find($geofenceId);

            Log::info('Attempting to get entry time for unit', [
                'unit' => $unit->name,
                'geofence' => $geofence->name,
                'wialon_unit_id' => $unit->wialon_unit_id
            ]);

            $entryTime = $this->getWialonEntryTime($unit, $geofence);

            Log::info('Got entry time', [
                'unit' => $unit->name,
                'geofence' => $geofence->name,
                'entry_time' => $entryTime ? $entryTime->toDateTimeString() : 'null',
                'fallback_used' => $entryTime ? 'no' : 'yes'
            ]);

            $unit->geofences()->attach($geofenceId, [
                'entered_at' => $entryTime ?: now(),
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        // Only detach geofences the unit has exited
        $geofencesToDetach = array_diff($currentGeofenceIds, $newGeofenceIds);
        $unit->geofences()->detach($geofencesToDetach);
    }
    /**
     * Get actual entry time from Wialon historical data
     */
    private function getWialonEntryTime($unit, $geofence)
    {
        // Use the unit's last position time from Wialon data
        if (isset($unit->unit_details['pos']['t'])) {
            $wialonTimestamp = $unit->unit_details['pos']['t'];
            Log::info('Using Wialon position timestamp', [
                'unit' => $unit->name,
                'timestamp' => $wialonTimestamp,
                'date' => date('Y-m-d H:i:s', $wialonTimestamp)
            ]);
            return \Carbon\Carbon::createFromTimestamp($wialonTimestamp);
        }

        // Fallback to unit's last position time
        if ($unit->last_position_time) {
            Log::info('Using unit last_position_time', [
                'unit' => $unit->name,
                'time' => $unit->last_position_time
            ]);
            return $unit->last_position_time;
        }

        Log::warning('No timestamp available, using current time', [
            'unit' => $unit->name
        ]);
        return now();
    }

    /**
     * Get when a unit entered a specific geofence from historical data
     */
    private function getGeofenceEntryTimeFromHistory($wialonService, $unitId, $geofenceCoordinates, $searchDays = 7)
    {
        $timeTo = time();
        $timeFrom = $timeTo - ($searchDays * 24 * 60 * 60);

        Log::info('Searching historical data for unit', [
            'unit_id' => $unitId,
            'time_from' => date('Y-m-d H:i:s', $timeFrom),
            'time_to' => date('Y-m-d H:i:s', $timeTo)
        ]);

        try {
            $history = $wialonService->apiCall('messages/load_last', [
                'itemId' => $unitId,
                'lastTime' => $timeFrom,
                'lastCount' => 0,
                'flags' => 1,
                'flagsMask' => 1,
                'loadCount' => 1000
            ]);

            Log::info('Historical data response', [
                'unit_id' => $unitId,
                'has_messages' => isset($history['messages']),
                'message_count' => isset($history['messages']) ? count($history['messages']) : 0,
                'response_keys' => array_keys($history ?? [])
            ]);

            // Rest of the method...
        } catch (\Exception $e) {
            Log::error('Wialon historical API call failed', [
                'unit_id' => $unitId,
                'error' => $e->getMessage(),
                'api_params' => [
                    'itemId' => $unitId,
                    'lastTime' => $timeFrom,
                    'lastCount' => 0,
                    'flags' => 1,
                    'flagsMask' => 1,
                    'loadCount' => 1000
                ]
            ]);
            return null;
        }
    }

    /**
     * Log geofence entry/exit event
     */
    private function logGeofenceEvent($unit, $geofenceId, $eventType)
    {
        GeofenceEvent::create([
            'unit_id' => $unit->id,
            'geofence_id' => $geofenceId,
            'event_type' => $eventType,
            'event_time' => now(),
            'latitude' => $unit->latitude,
            'longitude' => $unit->longitude,
            'unit_data' => [
                'name' => $unit->name,
                'wialon_unit_id' => $unit->wialon_unit_id,
                'last_position_time' => $unit->last_position_time
            ]
        ]);

        // Log for monitoring
        Log::info("Geofence {$eventType}", [
            'unit' => $unit->name,
            'geofence_id' => $geofenceId,
            'event_type' => $eventType,
            'latitude' => $unit->latitude,
            'longitude' => $unit->longitude
        ]);
    }

    /**
     * Process a single unit for geofence detection (useful for real-time updates)
     */
    public function processUnitGeofenceDetection($unit)
    {
        if (!$unit->latitude || !$unit->longitude) {
            return;
        }

        $unitPoint = [$unit->latitude, $unit->longitude];
        $currentGeofenceIds = $unit->geofences->pluck('id')->toArray();
        $newGeofenceIds = [];

        $geofences = Geofence::where('is_active', true)->get();

        foreach ($geofences as $geofence) {
            if ($this->isPointInPolygon($unitPoint, $geofence->coordinates)) {
                $newGeofenceIds[] = $geofence->id;

                // Check if this is a new entry
                if (!in_array($geofence->id, $currentGeofenceIds)) {
                    $this->logGeofenceEvent($unit, $geofence->id, 'entered');
                }
            }
        }

        // Check for exits
        $exitedGeofenceIds = array_diff($currentGeofenceIds, $newGeofenceIds);
        foreach ($exitedGeofenceIds as $geofenceId) {
            $this->logGeofenceEvent($unit, $geofenceId, 'exited');
        }

        // Update relationships
        $this->updateUnitGeofenceRelationship($unit, $newGeofenceIds, $currentGeofenceIds);
    }

    /**
     * Sync all geofences from Wialon to local database
     */
    public function syncGeofencesFromWialon($token)
    {
        $wialonService = new WialonService();

        if (!$wialonService->login($token)) {
            throw new \Exception('Failed to authenticate with Wialon');
        }

        // Get all resources with zones
        $resourcesData = $wialonService->apiCall('core/search_items', [
            'spec' => [
                'itemsType' => 'avl_resource',
                'propName' => 'sys_name',
                'propValueMask' => '*',
                'sortType' => 'sys_name'
            ],
            'force' => 1,
            'flags' => 1,
            'from' => 0,
            'to' => 0
        ]);

        $syncedGeofences = [];

        if (isset($resourcesData['items'])) {
            foreach ($resourcesData['items'] as $resource) {
                try {
                    $zonesData = $wialonService->apiCall('resource/get_zone_data', [
                        'itemId' => $resource['id']
                    ]);

                    if (is_array($zonesData)) {
                        foreach ($zonesData as $zoneData) {
                            if (isset($zoneData['n']) && isset($zoneData['p'])) {
                                $geofence = Geofence::updateOrCreate(
                                    ['name' => $zoneData['n']],
                                    [
                                        'description' => $zoneData['d'] ?? ('From resource: ' . $resource['nm']),
                                        'coordinates' => $this->parseWialonZone($zoneData),
                                        'color' => $this->convertWialonColor($zoneData['c'] ?? 0),
                                        'is_active' => true
                                    ]
                                );

                                $syncedGeofences[] = $geofence;

                                Log::info('Geofence synced', [
                                    'name' => $geofence->name,
                                    'resource' => $resource['nm']
                                ]);
                            }
                        }
                    }
                } catch (\Exception $e) {
                    Log::error('Error processing resource zones', [
                        'resource' => $resource['nm'],
                        'resource_id' => $resource['id'],
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }

        return $syncedGeofences;
    }

    /**
     * Get geofences from a specific Wialon resource
     */
    public function getResourceGeofences($resourceId, $token)
    {
        $wialonService = new WialonService();

        if (!$wialonService->login($token)) {
            throw new \Exception('Failed to authenticate with Wialon');
        }

        return $wialonService->apiCall('resource/get_zone_data', [
            'itemId' => $resourceId
        ]);
    }

    /**
     * Parse Wialon zone data into coordinate array
     */
    private function parseWialonZone($zoneData)
    {
        $coordinates = [];

        if (isset($zoneData['p']) && is_array($zoneData['p'])) {
            foreach ($zoneData['p'] as $point) {
                if (isset($point['x']) && isset($point['y'])) {
                    $coordinates[] = [$point['y'], $point['x']]; // [lat, lng]
                }
            }

            // For circular zones (type 3), create a polygon from center + radius
            if (isset($zoneData['t']) && $zoneData['t'] == 3 && count($coordinates) == 1) {
                $center = $coordinates[0];
                $radius = $zoneData['p'][0]['r'] ?? 100; // radius in meters
                $coordinates = $this->createCirclePolygon($center[0], $center[1], $radius);
            }
        }

        return $coordinates;
    }

    /**
     * Convert Wialon integer color to hex
     */
    private function convertWialonColor($wialonColor)
    {
        $hex = sprintf("#%06X", $wialonColor & 0xFFFFFF);
        return substr($hex, 0, 7);
    }

    /**
     * Create polygon points for circular geofences
     */
    private function createCirclePolygon($lat, $lng, $radiusMeters, $points = 16)
    {
        $coordinates = [];
        $earthRadius = 6371000; // Earth radius in meters

        for ($i = 0; $i < $points; $i++) {
            $angle = ($i * 360 / $points) * (M_PI / 180);

            $latOffset = ($radiusMeters * cos($angle)) / $earthRadius * (180 / M_PI);
            $lngOffset = ($radiusMeters * sin($angle)) / ($earthRadius * cos($lat * M_PI / 180)) * (180 / M_PI);

            $coordinates[] = [$lat + $latOffset, $lng + $lngOffset];
        }

        // Close the polygon
        $coordinates[] = $coordinates[0];

        return $coordinates;
    }

    public function resetAllGeofenceRelationships()
    {
        // Clear all existing relationships
        DB::table('geofence_units')->delete();

        // Recreate them with proper timestamps from Wialon history
        $this->updateUnitGeofenceRelationships();
    }
}
