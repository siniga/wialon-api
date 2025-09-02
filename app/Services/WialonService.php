<?php

namespace App\Services;

use App\Models\Geofence;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WialonService
{
    private $apiUrl;
    private $sessionId;

    public function __construct()
    {
        $this->apiUrl = 'https://hst-api.wialon.com/wialon/ajax.html';
        $this->sessionId = null;
    }

    /**
     * Login to Wialon using token
     */
    public function login($token)
    {
        try {
            $response = Http::asForm()->post($this->apiUrl, [
                'svc' => 'token/login',
                'params' => json_encode(['token' => $token])
            ]);

            $data = $response->json();

            if (isset($data['eid'])) {
                $this->sessionId = $data['eid'];
                return true;
            }

            Log::error('Wialon login failed', $data);
            return false;
        } catch (\Exception $e) {
            Log::error('Wialon login exception', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Make API call to Wialon
     */
    public function apiCall($service, $params = [])
    {
        if (!$this->sessionId) {
            throw new \Exception('Not authenticated with Wialon');
        }

        try {
            $response = Http::asForm()->post($this->apiUrl, [
                'sid' => $this->sessionId,
                'svc' => $service,
                'params' => json_encode($params)
            ]);

            $data = $response->json();

            if (isset($data['error']) && $data['error'] !== 0) {
                throw new \Exception("Wialon API Error: " . $data['error']);
            }

            return $data;
        } catch (\Exception $e) {
            Log::error('Wialon API call failed', [
                'service' => $service,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Get all units with position data from Wialon
     */
    public function getUnits()
    {
        return $this->apiCall('core/search_items', [
            'spec' => [
                'itemsType' => 'avl_unit',
                'propName' => 'sys_name',
                'propValueMask' => '*',
                'sortType' => 'sys_name'
            ],
            'force' => 1,
            'flags' => 1025, // 1 (basic) + 1024 (position) = 1025
            'from' => 0,
            'to' => 0
        ]);
    }

    /**
     * Enhanced geofence sync with multiple fallback strategies
     */
    public function syncGeofencesWithFallbacks()
    {
        $syncedGeofences = [];
        $errors = [];

        // Strategy 1: Get resources with maximum flags for complete data
        $resourcesData = $this->getResourcesWithMaxFlags();

        if (isset($resourcesData['items']) && !empty($resourcesData['items'])) {
            foreach ($resourcesData['items'] as $resource) {
                try {
                    Log::info('Processing resource', [
                        'resource_id' => $resource['id'],
                        'resource_name' => $resource['nm'] ?? 'Unknown'
                    ]);

                    $zones = $this->getZonesWithMultipleStrategies($resource['id']);

                    if (!empty($zones)) {
                        $processed = $this->processZones($zones, $resource);
                        $syncedGeofences = array_merge($syncedGeofences, $processed);
                    } else {
                        Log::warning('No zones found for resource', [
                            'resource_id' => $resource['id'],
                            'resource_name' => $resource['nm'] ?? 'Unknown'
                        ]);
                    }
                } catch (\Exception $e) {
                    $error = [
                        'resource_id' => $resource['id'],
                        'resource_name' => $resource['nm'] ?? 'Unknown',
                        'error' => $e->getMessage()
                    ];
                    $errors[] = $error;
                    Log::error('Error processing resource', $error);
                }
            }
        }

        // Strategy 2: If no zones found, try specific known resource IDs
        if (empty($syncedGeofences)) {
            $knownResourceIds = $this->getKnownResourceIds($resourcesData);
            foreach ($knownResourceIds as $resourceId) {
                try {
                    $zones = $this->getZonesWithMultipleStrategies($resourceId);
                    if (!empty($zones)) {
                        $processed = $this->processZones($zones, ['id' => $resourceId, 'nm' => "Resource_$resourceId"]);
                        $syncedGeofences = array_merge($syncedGeofences, $processed);
                    }
                } catch (\Exception $e) {
                    Log::error("Failed to sync resource $resourceId", ['error' => $e->getMessage()]);
                }
            }
        }

        return [
            'synced_geofences' => $syncedGeofences,
            'errors' => $errors,
            'total_synced' => count($syncedGeofences),
            'total_errors' => count($errors)
        ];
    }

    /**
     * Get resources with maximum possible flags
     */
    private function getResourcesWithMaxFlags()
    {
        $flagCombinations = [
            4294967295, // All flags (maximum value)
            1073741823, // High flags
            16777215,   // Medium flags
            1,          // Basic flags
        ];

        foreach ($flagCombinations as $flags) {
            try {
                $result = $this->apiCall('core/search_items', [
                    'spec' => [
                        'itemsType' => 'avl_resource',
                        'propName' => 'sys_name',
                        'propValueMask' => '*',
                        'sortType' => 'sys_name'
                    ],
                    'force' => 1,
                    'flags' => $flags,
                    'from' => 0,
                    'to' => 0
                ]);

                if (isset($result['items']) && !empty($result['items'])) {
                    Log::info("Successfully retrieved resources with flags: $flags", [
                        'resource_count' => count($result['items'])
                    ]);
                    return $result;
                }
            } catch (\Exception $e) {
                Log::warning("Failed to get resources with flags $flags", ['error' => $e->getMessage()]);
                continue;
            }
        }

        throw new \Exception('Failed to retrieve any resources from Wialon');
    }

    /**
     * Try multiple strategies to get zones from a resource
     */
    private function getZonesWithMultipleStrategies($resourceId)
    {
        $strategies = [
            // Strategy 1: No column restrictions
            function () use ($resourceId) {
                return $this->apiCall('resource/get_zone_data', [
                    'itemId' => $resourceId
                ]);
            },

            // Strategy 2: With basic columns
            function () use ($resourceId) {
                return $this->apiCall('resource/get_zone_data', [
                    'itemId' => $resourceId,
                    'col' => [0, 1, 2, 3, 4, 5]
                ]);
            },

            // Strategy 3: Extended columns
            function () use ($resourceId) {
                return $this->apiCall('resource/get_zone_data', [
                    'itemId' => $resourceId,
                    'col' => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10]
                ]);
            },

            // Strategy 4: Single column attempts
            function () use ($resourceId) {
                for ($i = 0; $i <= 10; $i++) {
                    try {
                        $result = $this->apiCall('resource/get_zone_data', [
                            'itemId' => $resourceId,
                            'col' => [$i]
                        ]);
                        if (is_array($result) && !empty($result)) {
                            return $result;
                        }
                    } catch (\Exception $e) {
                        continue;
                    }
                }
                return null;
            }
        ];

        foreach ($strategies as $index => $strategy) {
            try {
                $zones = $strategy();
                if (is_array($zones) && !empty($zones)) {
                    Log::info("Successfully retrieved zones using strategy " . ($index + 1), [
                        'resource_id' => $resourceId,
                        'zone_count' => count($zones)
                    ]);
                    return $zones;
                }
            } catch (\Exception $e) {
                Log::warning("Strategy " . ($index + 1) . " failed for resource $resourceId", [
                    'error' => $e->getMessage()
                ]);
                continue;
            }
        }

        return [];
    }

    /**
     * Process zones into geofence models
     */
    private function processZones($zones, $resource)
    {
        $processedGeofences = [];

        foreach ($zones as $zoneData) {
            try {
                if (!$this->isValidZoneData($zoneData)) {
                    Log::warning('Invalid zone data', [
                        'zone_data' => $zoneData,
                        'resource' => $resource['nm'] ?? 'Unknown'
                    ]);
                    continue;
                }

                $coordinates = $this->parseWialonZone($zoneData);

                if (empty($coordinates)) {
                    Log::warning('Failed to parse zone coordinates', [
                        'zone_name' => $zoneData['n'] ?? 'Unknown',
                        'zone_data' => $zoneData
                    ]);
                    continue;
                }

                $geofence = Geofence::updateOrCreate(
                    ['name' => $zoneData['n']],
                    [
                        'description' => $this->buildDescription($zoneData, $resource),
                        'coordinates' => $coordinates,
                        'color' => $this->convertWialonColor($zoneData['c'] ?? 0),
                        'is_active' => true
                    ]
                );

                $processedGeofences[] = $geofence;

                Log::info('Geofence processed successfully', [
                    'name' => $geofence->name,
                    'coordinates_count' => count($coordinates),
                    'resource' => $resource['nm'] ?? 'Unknown'
                ]);
            } catch (\Exception $e) {
                Log::error('Error processing individual zone', [
                    'zone_name' => $zoneData['n'] ?? 'Unknown',
                    'error' => $e->getMessage(),
                    'zone_data' => $zoneData
                ]);
            }
        }

        return $processedGeofences;
    }

    /**
     * Validate zone data structure
     */
    private function isValidZoneData($zoneData)
    {
        return isset($zoneData['n']) && // Has name
            isset($zoneData['p']) && // Has points
            is_array($zoneData['p']) && // Points is array
            !empty($zoneData['p']); // Points not empty
    }

    /**
     * Build description from zone and resource data
     */
    private function buildDescription($zoneData, $resource)
    {
        $parts = [];

        if (isset($zoneData['d']) && !empty($zoneData['d'])) {
            $parts[] = $zoneData['d'];
        }

        if (isset($resource['nm'])) {
            $parts[] = 'From resource: ' . $resource['nm'];
        }

        if (isset($zoneData['t'])) {
            $typeNames = [
                1 => 'Polygon',
                2 => 'Circle',
                3 => 'Circle',
                4 => 'Route'
            ];
            $parts[] = 'Type: ' . ($typeNames[$zoneData['t']] ?? 'Unknown');
        }

        return implode(' | ', $parts);
    }

    /**
     * Get known resource IDs from the response
     */
    private function getKnownResourceIds($resourcesData)
    {
        $knownIds = [];

        if (isset($resourcesData['items'])) {
            foreach ($resourcesData['items'] as $resource) {
                if (isset($resource['id'])) {
                    $knownIds[] = $resource['id'];
                }
            }
        }

        // Add hardcoded resource IDs
        $hardcodedIds = [
            600847821, // Ruvuma Project
        ];

        return array_unique(array_merge($knownIds, $hardcodedIds));
    }

    /**
     * Parse Wialon zone data into coordinate array
     */
    private function parseWialonZone($zoneData)
    {
        $coordinates = [];

        if (!isset($zoneData['p']) || !is_array($zoneData['p'])) {
            return $coordinates;
        }

        foreach ($zoneData['p'] as $point) {
            if (isset($point['x']) && isset($point['y'])) {
                $coordinates[] = [(float)$point['y'], (float)$point['x']]; // [lat, lng]
            }
        }

        // Handle circular zones (type 3)
        if (isset($zoneData['t']) && $zoneData['t'] == 3 && count($coordinates) == 1) {
            $center = $coordinates[0];
            $radius = $zoneData['p'][0]['r'] ?? 100;
            $coordinates = $this->createCirclePolygon($center[0], $center[1], $radius);
        }

        return $coordinates;
    }

    /**
     * Convert Wialon integer color to hex
     */
    private function convertWialonColor($wialonColor)
    {
        if (!is_numeric($wialonColor)) {
            return '#FF0000';
        }

        $hex = sprintf("#%06X", abs((int)$wialonColor) & 0xFFFFFF);
        return substr($hex, 0, 7);
    }

    /**
     * Create polygon points for circular geofences
     */
    private function createCirclePolygon($lat, $lng, $radiusMeters, $points = 20)
    {
        $coordinates = [];
        $earthRadius = 6371000;

        for ($i = 0; $i < $points; $i++) {
            $angle = ($i * 360 / $points) * (M_PI / 180);

            $latOffset = ($radiusMeters * cos($angle)) / $earthRadius * (180 / M_PI);
            $lngOffset = ($radiusMeters * sin($angle)) / ($earthRadius * cos($lat * M_PI / 180)) * (180 / M_PI);

            $coordinates[] = [$lat + $latOffset, $lng + $lngOffset];
        }

        $coordinates[] = $coordinates[0];
        return $coordinates;
    }

    /**
     * Get historical data for a unit within a time period
     */
    public function getUnitHistory($unitId, $timeFrom, $timeTo)
    {
        return $this->apiCall('messages/load_last', [
            'itemId' => $unitId,
            'lastTime' => $timeFrom,
            'lastCount' => 0,
            'flags' => 1, // Position data
            'flagsMask' => 1,
            'loadCount' => 1000
        ]);
    }

    /**
     * Get when a unit entered a specific geofence
     */
    public function getGeofenceEntryTime($unitId, $geofenceCoordinates, $searchDays = 7)
    {
        $timeTo = time();
        $timeFrom = $timeTo - ($searchDays * 24 * 60 * 60); // Search back X days

        $history = $this->getUnitHistory($unitId, $timeFrom, $timeTo);

        if (!isset($history['messages']) || empty($history['messages'])) {
            return null;
        }

        // Sort messages by time (oldest first)
        $messages = $history['messages'];
        usort($messages, function ($a, $b) {
            return $a['t'] - $b['t'];
        });

        $wasInside = false;

        foreach ($messages as $message) {
            if (!isset($message['pos'])) continue;

            $lat = $message['pos']['y'];
            $lng = $message['pos']['x'];
            $isInside = $this->isPointInPolygon([$lat, $lng], $geofenceCoordinates);

            // Found entry point - was outside, now inside
            if (!$wasInside && $isInside) {
                return $message['t']; // Return Unix timestamp
            }

            $wasInside = $isInside;
        }

        return null; // No entry found in search period
    }

    /**
     * Point in polygon check (copy from GeofenceService or make shared)
     */
    private function isPointInPolygon($point, $polygon)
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
}
