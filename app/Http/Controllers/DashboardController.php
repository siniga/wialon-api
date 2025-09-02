<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Models\Geofence;
use App\Models\GeofenceEvent;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get all dashboard data
     */
    public function getDashboardData()
    {
        $units = Unit::with('geofences')
            ->where('is_active', true)
            ->whereNotNull(['latitude', 'longitude'])
            ->get()
            ->map(function ($unit) {
                return [
                    'id' => $unit->id,
                    'wialon_unit_id' => $unit->wialon_unit_id,
                    'name' => $unit->name,
                    'latitude' => (float) $unit->latitude,
                    'longitude' => (float) $unit->longitude,
                    'last_position_time' => $unit->last_position_time,
                    'geofences' => $unit->geofences->map(function ($geofence) {
                        return [
                            'id' => $geofence->id,
                            'name' => $geofence->name,
                            'color' => $geofence->color
                        ];
                    }),
                    'status' => $this->getUnitStatus($unit)
                ];
            });

        $geofences = Geofence::where('is_active', true)
            ->withCount('unitsInside')
            ->get()
            ->map(function ($geofence) {
                return [
                    'id' => $geofence->id,
                    'name' => $geofence->name,
                    'description' => $geofence->description,
                    'color' => $geofence->color,
                    'coordinates' => $geofence->coordinates,
                    'units_count' => $geofence->units_inside_count
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'units' => $units,
                'geofences' => $geofences,
                'summary' => [
                    'total_units' => $units->count(),
                    'active_units' => $units->filter(fn($unit) => $unit['status'] === 'online')->count(),
                    'units_in_geofences' => $units->filter(fn($unit) => count($unit['geofences']) > 0)->count(),
                    'total_geofences' => $geofences->count(),
                    'last_updated' => now()
                ]
            ]
        ]);
    }

    /**
     * Get recent geofence events
     */
    public function getRecentEvents(Request $request)
    {
        $limit = $request->get('limit', 20);
        $hours = $request->get('hours', 24); // Last 24 hours by default

        $events = GeofenceEvent::with(['unit', 'geofence'])
            ->where('event_time', '>=', Carbon::now()->subHours($hours))
            ->orderBy('event_time', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($event) {
                return [
                    'id' => $event->id,
                    'unit_id' => $event->unit_id,
                    'unit_name' => $event->unit->name,
                    'geofence_id' => $event->geofence_id,
                    'geofence_name' => $event->geofence->name,
                    'geofence_color' => $event->geofence->color,
                    'event_type' => $event->event_type,
                    'event_time' => $event->event_time,
                    'latitude' => $event->latitude,
                    'longitude' => $event->longitude,
                    'time_ago' => $event->event_time->diffForHumans()
                ];
            });

        return response()->json([
            'success' => true,
            'events' => $events,
            'total' => $events->count()
        ]);
    }

    /**
     * Get statistics for charts
     */
    public function getStatistics(Request $request)
    {
        $days = $request->get('days', 7);
        $startDate = Carbon::now()->subDays($days);

        // Events by day
        $eventsByDay = GeofenceEvent::where('event_time', '>=', $startDate)
            ->selectRaw('DATE(event_time) as date, event_type, COUNT(*) as count')
            ->groupBy('date', 'event_type')
            ->orderBy('date')
            ->get()
            ->groupBy('date');

        $chartData = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i)->format('Y-m-d');
            $dayEvents = $eventsByDay->get($date, collect());
            
            $chartData[] = [
                'date' => $date,
                'entered' => $dayEvents->where('event_type', 'entered')->sum('count'),
                'exited' => $dayEvents->where('event_type', 'exited')->sum('count')
            ];
        }

        // Most active units
        $activeUnits = GeofenceEvent::with('unit')
            ->where('event_time', '>=', $startDate)
            ->selectRaw('unit_id, COUNT(*) as events_count')
            ->groupBy('unit_id')
            ->orderBy('events_count', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($item) {
                return [
                    'unit_name' => $item->unit->name,
                    'events_count' => $item->events_count
                ];
            });

        return response()->json([
            'success' => true,
            'statistics' => [
                'events_by_day' => $chartData,
                'most_active_units' => $activeUnits,
                'period' => "{$days} days"
            ]
        ]);
    }

    /**
     * Get unit details
     */
    public function getUnitDetails($id)
    {
        $unit = Unit::with('geofences')->findOrFail($id);
        
        $recentEvents = GeofenceEvent::with('geofence')
            ->where('unit_id', $id)
            ->orderBy('event_time', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($event) {
                return [
                    'geofence_name' => $event->geofence->name,
                    'event_type' => $event->event_type,
                    'event_time' => $event->event_time,
                    'time_ago' => $event->event_time->diffForHumans()
                ];
            });

        return response()->json([
            'success' => true,
            'unit' => [
                'id' => $unit->id,
                'name' => $unit->name,
                'wialon_unit_id' => $unit->wialon_unit_id,
                'latitude' => $unit->latitude,
                'longitude' => $unit->longitude,
                'last_position_time' => $unit->last_position_time,
                'status' => $this->getUnitStatus($unit),
                'current_geofences' => $unit->geofences->map(function ($geofence) {
                    return [
                        'id' => $geofence->id,
                        'name' => $geofence->name,
                        'color' => $geofence->color
                    ];
                }),
                'recent_events' => $recentEvents,
                'unit_details' => $unit->unit_details
            ]
        ]);
    }

    /**
     * Force sync (manual trigger)
     */
    public function forceSync(Request $request)
    {
        $token = $request->input('token') ?? env('WIALON_TOKEN');
        
        if (!$token) {
            return response()->json(['error' => 'Wialon token required'], 400);
        }

        try {
            \Illuminate\Support\Facades\Artisan::call('wialon:sync', ['--token' => $token]);
            
            return response()->json([
                'success' => true,
                'message' => 'Sync completed successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    private function getUnitStatus($unit)
    {
        if (!$unit->last_position_time) {
            return 'offline';
        }
        
        $lastUpdate = Carbon::parse($unit->last_position_time);
        $minutesSinceUpdate = $lastUpdate->diffInMinutes(now());
        
        if ($minutesSinceUpdate <= 10) {
            return 'online';
        } elseif ($minutesSinceUpdate <= 30) {
            return 'idle';
        } else {
            return 'offline';
        }
    }
}