<?php

namespace App\Http\Controllers;

use App\Models\Geofence;
use App\Models\Unit;
use App\Services\GeofenceService;
use Illuminate\Http\Request;

class GeofenceController extends Controller
{

    protected $geofenceService;

    public function __construct(GeofenceService $geofenceService)
    {
        $this->geofenceService = $geofenceService;
    }

    // List all geofences with units inside
    public function index()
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

        $geofences = Geofence::with('unitsInside')
            ->where('is_active', true)
            ->whereIn('name', $targetGeofenceNames)
            ->get();

        return response()->json([
            'success' => true,
            'geofences' => $geofences
        ]);
    }



    public function getRecentEvents(Request $request)
    {
        $limit = $request->get('limit', 50);

        $events = \App\Models\GeofenceEvent::with(['unit', 'geofence'])
            ->orderBy('event_time', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($event) {
                return [
                    'id' => $event->id,
                    'unit' => $event->unit->name,
                    'geofence' => $event->geofence->name,
                    'event_type' => $event->event_type,
                    'event_time' => $event->event_time,
                    'location' => [
                        'latitude' => $event->latitude,
                        'longitude' => $event->longitude
                    ]
                ];
            });

        return response()->json([
            'success' => true,
            'events' => $events
        ]);
    }
    // Create a test geofence
    public function store(Request $request)
    {
        $geofence = Geofence::create([
            'name' => $request->name,
            'description' => $request->description,
            'coordinates' => $request->coordinates, // Array of [lat, lng] points
            'color' => $request->color ?? '#FF0000',
            'is_active' => true
        ]);

        return response()->json([
            'success' => true,
            'geofence' => $geofence
        ]);
    }

    // Get specific geofence with its units
    public function show($id)
    {
        $geofence = Geofence::with('unitsInside')->findOrFail($id);

        return response()->json([
            'success' => true,
            'geofence' => $geofence
        ]);
    }


    // Add this new method
    public function updateGeofenceRelationships()
    {
        $this->geofenceService->updateUnitGeofenceRelationships();

        return response()->json([
            'success' => true,
            'message' => 'Geofence relationships updated successfully'
        ]);
    }
}
