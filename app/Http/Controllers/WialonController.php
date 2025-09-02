<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Models\Geofence;
use App\Services\GeofenceService;
use App\Services\WialonService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WialonController extends Controller
{
    protected $wialonService;
    protected $geofenceService;

    public function __construct(WialonService $wialonService, GeofenceService $geofenceService)
    {
        $this->wialonService = $wialonService;
        $this->geofenceService = $geofenceService;
    }

    /**
     * Get all units with their geofence assignments
     */
    public function getUnitsWithGeofences()
    {
        $targetGeofenceNames = [
            'Fantuzzi - Kilimo',
            'Fantuzzi Three',
            'Fantuzzi - Kioo',
            'Port - Bandarini',
            'Port Parking',
            'Buza-Oympic Petrol Station',
            'GSM - Nelson Mandela',
            'Tazara Offices-Workshop'
        ];

        // Get target geofence IDs for better performance
        $targetGeofenceIds = Geofence::whereIn('name', $targetGeofenceNames)
            ->pluck('id')
            ->toArray();

        // Only get units that have relationships with target geofences
        $units = \App\Models\Unit::whereHas('geofences', function($query) use ($targetGeofenceIds) {
                $query->whereIn('geofences.id', $targetGeofenceIds);
            })
            ->with(['geofences' => function($query) use ($targetGeofenceNames) {
                $query->whereIn('name', $targetGeofenceNames)
                      ->withPivot('entered_at');
            }])
            ->where('is_active', true)
            ->get()
            ->map(function ($unit) {
                return [
                    'id' => $unit->id,
                    'wialon_unit_id' => $unit->wialon_unit_id,
                    'name' => $unit->name,
                    'position' => [
                        'latitude' => $unit->latitude,
                        'longitude' => $unit->longitude,
                        'last_update' => $unit->last_position_time
                    ],
                    'geofences' => $unit->geofences->map(function ($geofence) {
                        return [
                            'id' => $geofence->id,
                            'name' => $geofence->name,
                            'color' => $geofence->color,
                            'entered_at' => $geofence->pivot->entered_at
                        ];
                    }),
                    'unit_details' => $unit->unit_details
                ];
            });

        return response()->json([
            'success' => true,
            'units' => $units->toArray(),
            'total_units' => $units->count(),
            'units_in_geofences' => $units->count()
        ]);
    }

    /**
     * Enhanced geofence sync with problem resolution
     */
    public function syncGeofencesEnhanced(Request $request)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['error' => 'Wialon token required'], 400);
        }

        try {
            if (!$this->wialonService->login($token)) {
                return response()->json(['error' => 'Failed to authenticate with Wialon'], 401);
            }

            $result = $this->wialonService->syncGeofencesWithFallbacks();

            return response()->json([
                'success' => true,
                'message' => 'Enhanced geofence sync completed',
                'total_synced' => $result['total_synced'],
                'total_errors' => $result['total_errors'],
                'synced_geofences' => collect($result['synced_geofences'])->map(function ($geofence) {
                    return [
                        'id' => $geofence->id,
                        'name' => $geofence->name,
                        'coordinates_count' => count($geofence->coordinates),
                        'color' => $geofence->color
                    ];
                })->toArray(),
                'errors' => $result['errors']
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sync units from Wialon API
     */
    public function syncUnits(Request $request)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['error' => 'Wialon token required'], 400);
        }

        try {
            if (!$this->wialonService->login($token)) {
                return response()->json(['error' => 'Failed to authenticate with Wialon'], 401);
            }

            $unitsData = $this->wialonService->getUnits();
            $syncedUnits = [];

            foreach ($unitsData['items'] as $wialonUnit) {
                $unit = Unit::updateOrCreate(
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

                $syncedUnits[] = $unit;
            }

            // Update geofence relationships after syncing units
            $this->geofenceService->updateUnitGeofenceRelationships();

            return response()->json([
                'success' => true,
                'message' => 'Units synced successfully',
                'synced_count' => count($syncedUnits)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Test Wialon connection
     */
    public function testConnection(Request $request)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['error' => 'Wialon token required'], 400);
        }

        try {
            $loginSuccess = $this->wialonService->login($token);

            return response()->json([
                'success' => $loginSuccess,
                'message' => $loginSuccess ? 'Connection successful' : 'Connection failed'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get detailed zone data from specific resource
     */
    public function getResourceGeofences(Request $request, $resourceId)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['error' => 'Wialon token required'], 400);
        }

        try {
            $geofences = $this->geofenceService->getResourceGeofences($resourceId, $token);

            return response()->json([
                'success' => true,
                'resource_id' => $resourceId,
                'geofences_count' => is_array($geofences) ? count($geofences) : 0,
                'geofences' => $geofences
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Force sync both units and geofences
     */
    public function fullSync(Request $request)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['error' => 'Wialon token required'], 400);
        }

        try {
            // Sync geofences first
            $syncedGeofences = $this->geofenceService->syncGeofencesFromWialon($token);

            // Then sync units
            if (!$this->wialonService->login($token)) {
                return response()->json(['error' => 'Failed to authenticate with Wialon'], 401);
            }

            $unitsData = $this->wialonService->getUnits();
            $syncedUnits = [];

            foreach ($unitsData['items'] as $wialonUnit) {
                $unit = Unit::updateOrCreate(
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

                $syncedUnits[] = $unit;
            }

            // Update geofence relationships and detect events
            $this->geofenceService->updateUnitGeofenceRelationships();

            return response()->json([
                'success' => true,
                'message' => 'Full sync completed successfully',
                'synced_geofences' => count($syncedGeofences),
                'synced_units' => count($syncedUnits)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}