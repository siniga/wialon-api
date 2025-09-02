<?php

namespace App\Http\Controllers;

use App\Services\RealtimeGeofenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    private $realtimeService;

    public function __construct(RealtimeGeofenceService $realtimeService)
    {
        $this->realtimeService = $realtimeService;
    }

    /**
     * Handle Wialon webhook for real-time position updates
     */
    public function wialonWebhook(Request $request)
    {
        try {
            Log::info('Wialon webhook received', $request->all());

            $result = $this->realtimeService->handleWialonWebhook($request->all());

            return response()->json([
                'status' => 'received',
                'result' => $result
            ]);
        } catch (\Exception $e) {
            Log::error('Webhook processing failed', [
                'error' => $e->getMessage(),
                'payload' => $request->all()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Manual position update endpoint
     */
    public function updateUnitPosition(Request $request)
    {
        $request->validate([
            'unit_id' => 'required',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'name' => 'sometimes|string'
        ]);

        try {
            $unitData = [
                'id' => $request->unit_id,
                'name' => $request->name ?? "Unit_{$request->unit_id}",
                'latitude' => $request->latitude,
                'longitude' => $request->longitude
            ];

            $unit = $this->realtimeService->processUnitPositionUpdate($unitData);

            return response()->json([
                'success' => true,
                'message' => 'Position updated successfully',
                'unit' => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'latitude' => $unit->latitude,
                    'longitude' => $unit->longitude,
                    'last_update' => $unit->last_position_time
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Batch update multiple units
     */
    public function batchUpdateUnits(Request $request)
    {
        $request->validate([
            'units' => 'required|array',
            'units.*.unit_id' => 'required',
            'units.*.latitude' => 'required|numeric',
            'units.*.longitude' => 'required|numeric'
        ]);

        try {
            $unitsData = collect($request->units)->map(function ($unit) {
                return [
                    'id' => $unit['unit_id'],
                    'name' => $unit['name'] ?? "Unit_{$unit['unit_id']}",
                    'latitude' => $unit['latitude'],
                    'longitude' => $unit['longitude']
                ];
            })->toArray();

            $result = $this->realtimeService->batchProcessUnits($unitsData);

            return response()->json([
                'success' => $result['success'],
                'processed_count' => $result['processed'],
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
     * Test endpoint for webhook functionality
     */
    public function testWebhook(Request $request)
    {
        Log::info('Test webhook called', $request->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Webhook test received',
            'received_data' => $request->all(),
            'timestamp' => now()->toISOString()
        ]);
    }

    /**
     * Get real-time geofence events (for dashboard)
     */
    public function getRealtimeEvents(Request $request)
    {
        $limit = $request->get('limit', 50);
        $since = $request->get('since'); // ISO timestamp

        $query = \App\Models\GeofenceEvent::with(['unit', 'geofence'])
                    ->orderBy('event_time', 'desc')
                    ->limit($limit);

        if ($since) {
            $query->where('event_time', '>', $since);
        }

        $events = $query->get()->map(function ($event) {
            return [
                'id' => $event->id,
                'unit_id' => $event->unit_id,
                'unit_name' => $event->unit->name,
                'geofence_id' => $event->geofence_id,
                'geofence_name' => $event->geofence->name,
                'geofence_color' => $event->geofence->color,
                'event_type' => $event->event_type,
                'event_time' => $event->event_time->toISOString(),
                'latitude' => $event->latitude,
                'longitude' => $event->longitude,
                'time_ago' => $event->event_time->diffForHumans()
            ];
        });

        return response()->json([
            'success' => true,
            'events' => $events,
            'count' => $events->count(),
            'last_check' => now()->toISOString()
        ]);
    }
}