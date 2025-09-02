<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GeofenceController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\WialonController;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

//webhook routes (for real-time updates)
Route::post('/webhook/wialon', [WebhookController::class, 'wialonWebhook']);
Route::post('/webhook/test', [WebhookController::class, 'testWebhook']);
Route::post('/units/update-position', [WebhookController::class, 'updateUnitPosition']);
Route::post('/units/batch-update', [WebhookController::class, 'batchUpdateUnits']);
Route::get('/events/realtime', [WebhookController::class, 'getRealtimeEvents']);

//dashboard routes
Route::get('/dashboard/data', [DashboardController::class, 'getDashboardData']);
Route::get('/dashboard/events', [DashboardController::class, 'getRecentEvents']);
Route::get('/dashboard/statistics', [DashboardController::class, 'getStatistics']);
Route::get('/dashboard/units/{id}', [DashboardController::class, 'getUnitDetails']);
Route::post('/dashboard/sync', [DashboardController::class, 'forceSync']);

//geofence routes
Route::get('/geofences', [GeofenceController::class, 'index']);
Route::get('/geofences/events', [GeofenceController::class, 'getRecentEvents']);
Route::post('/geofences/update-relationships', [GeofenceController::class, 'updateGeofenceRelationships']);
Route::post('/geofences', [GeofenceController::class, 'store']);
Route::post('/geofences/reset-relationships', [GeofenceController::class, 'resetAllGeofenceRelationships']);
Route::get('/geofences/{id}', [GeofenceController::class, 'show']);

//wialon routes
Route::post('/wialon/sync-units', [WialonController::class, 'syncUnits']);
Route::post('/wialon/sync-geofences', [WialonController::class, 'syncGeofences']);
Route::post('/wialon/sync-geofences-enhanced', [WialonController::class, 'syncGeofencesEnhanced']);
Route::post('/wialon/full-sync', [WialonController::class, 'fullSync']);
Route::post('/wialon/test-connection', [WialonController::class, 'testConnection']);
Route::get('/wialon/units-with-geofences', [WialonController::class, 'getUnitsWithGeofences']);
Route::post('/wialon/resource/{resourceId}/geofences', [WialonController::class, 'getResourceGeofences']);

//debugging routes (can be removed in production)
Route::post('/wialon/get-complete-geofences', [WialonController::class, 'getCompleteGeofences']);
Route::post('/wialon/debug-geofences', [WialonController::class, 'debugDetailedZones']);