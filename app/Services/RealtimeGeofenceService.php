<?php

namespace App\Services;

use App\Models\Unit;
use App\Models\GeofenceEvent;
use App\Events\GeofenceAlert;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;

class RealtimeGeofenceService
{
    private $geofenceService;
    
    public function __construct(GeofenceService $geofenceService)
    {
        $this->geofenceService = $geofenceService;
    }

    /**
     * Process real-time unit position update
     */
    public function processUnitPositionUpdate($unitData)
    {
        try {
            // Update or create unit with new position
            $unit = Unit::updateOrCreate(
                ['wialon_unit_id' => $unitData['id']],
                [
                    'name' => $unitData['name'] ?? $unitData['nm'] ?? "Unit_{$unitData['id']}",
                    'latitude' => $unitData['latitude'] ?? $unitData['lat'] ?? $unitData['pos']['y'] ?? null,
                    'longitude' => $unitData['longitude'] ?? $unitData['lng'] ?? $unitData['pos']['x'] ?? null,
                    'last_position_time' => now(),
                    'unit_details' => $unitData,
                    'is_active' => true
                ]
            );

            if ($unit->latitude && $unit->longitude) {
                // Process geofence detection for this unit
                $events = $this->geofenceService->processUnitGeofenceDetection($unit);
                
                // Send real-time notifications for new events
                $this->processRealtimeNotifications($unit);
            }

            return $unit;
        } catch (\Exception $e) {
            Log::error('Failed to process unit position update', [
                'unit_data' => $unitData,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Process and send real-time notifications for recent events
     */
    private function processRealtimeNotifications($unit)
    {
        // Get events from the last minute (real-time window)
        $recentEvents = GeofenceEvent::with('geofence')
            ->where('unit_id', $unit->id)
            ->where('event_time', '>=', now()->subMinute())
            ->get();

        foreach ($recentEvents as $event) {
            $this->sendNotifications($unit, $event);
        }
    }

    /**
     * Send various types of notifications
     */
    private function sendNotifications($unit, $event)
    {
        $notificationData = [
            'unit_id' => $unit->id,
            'unit_name' => $unit->name,
            'geofence_id' => $event->geofence_id,
            'geofence_name' => $event->geofence->name,
            'event_type' => $event->event_type,
            'event_time' => $event->event_time,
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'message' => $this->generateNotificationMessage($unit, $event)
        ];

        // 1. Laravel Event (for real-time dashboard updates)
        event(new GeofenceAlert($notificationData));

        // 2. Email notifications (if configured)
        $this->sendEmailNotification($notificationData);

        // 3. Webhook notifications (if configured)
        $this->sendWebhookNotification($notificationData);

        // 4. Slack notifications (if configured)
        $this->sendSlackNotification($notificationData);

        Log::info('Real-time geofence notification sent', $notificationData);
    }

    /**
     * Generate notification message
     */
    private function generateNotificationMessage($unit, $event)
    {
        $action = $event->event_type === 'entered' ? 'entered' : 'exited';
        $emoji = $event->event_type === 'entered' ? '🟢' : '🔴';
        
        return "{$emoji} {$unit->name} has {$action} geofence '{$event->geofence->name}' at " . 
               $event->event_time->format('H:i:s');
    }

    /**
     * Send email notification
     */
    private function sendEmailNotification($data)
    {
        $emailRecipients = config('geofence.email_notifications', []);
        
        if (empty($emailRecipients)) {
            return;
        }

        try {
            Mail::send('emails.geofence-alert', $data, function ($message) use ($data, $emailRecipients) {
                $message->to($emailRecipients)
                       ->subject("Geofence Alert: {$data['unit_name']} - {$data['geofence_name']}");
            });
        } catch (\Exception $e) {
            Log::error('Failed to send email notification', [
                'error' => $e->getMessage(),
                'data' => $data
            ]);
        }
    }

    /**
     * Send webhook notification
     */
    private function sendWebhookNotification($data)
    {
        $webhookUrls = config('geofence.webhook_urls', []);
        
        if (empty($webhookUrls)) {
            return;
        }

        foreach ($webhookUrls as $url) {
            try {
                Http::timeout(10)->post($url, [
                    'type' => 'geofence_event',
                    'data' => $data,
                    'timestamp' => now()->toISOString()
                ]);
            } catch (\Exception $e) {
                Log::error('Failed to send webhook notification', [
                    'url' => $url,
                    'error' => $e->getMessage(),
                    'data' => $data
                ]);
            }
        }
    }

    /**
     * Send Slack notification
     */
    private function sendSlackNotification($data)
    {
        $slackWebhook = config('geofence.slack_webhook');
        
        if (!$slackWebhook) {
            return;
        }

        try {
            $color = $data['event_type'] === 'entered' ? 'good' : 'warning';
            
            Http::post($slackWebhook, [
                'attachments' => [
                    [
                        'color' => $color,
                        'title' => 'Geofence Alert',
                        'text' => $data['message'],
                        'fields' => [
                            [
                                'title' => 'Unit',
                                'value' => $data['unit_name'],
                                'short' => true
                            ],
                            [
                                'title' => 'Geofence',
                                'value' => $data['geofence_name'],
                                'short' => true
                            ],
                            [
                                'title' => 'Action',
                                'value' => ucfirst($data['event_type']),
                                'short' => true
                            ],
                            [
                                'title' => 'Time',
                                'value' => $data['event_time'],
                                'short' => true
                            ]
                        ]
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send Slack notification', [
                'error' => $e->getMessage(),
                'data' => $data
            ]);
        }
    }

    /**
     * Webhook receiver for Wialon position updates
     */
    public function handleWialonWebhook($payload)
    {
        try {
            // Parse Wialon webhook payload
            if (isset($payload['params']) && isset($payload['params']['units'])) {
                foreach ($payload['params']['units'] as $unitData) {
                    $this->processUnitPositionUpdate($unitData);
                }
            }
            
            return ['success' => true, 'processed_units' => count($payload['params']['units'] ?? [])];
        } catch (\Exception $e) {
            Log::error('Failed to handle Wialon webhook', [
                'payload' => $payload,
                'error' => $e->getMessage()
            ]);
            
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Batch process multiple unit updates (for manual sync)
     */
    public function batchProcessUnits($units)
    {
        $processedCount = 0;
        $errors = [];

        foreach ($units as $unitData) {
            try {
                $this->processUnitPositionUpdate($unitData);
                $processedCount++;
            } catch (\Exception $e) {
                $errors[] = [
                    'unit_id' => $unitData['id'] ?? 'unknown',
                    'error' => $e->getMessage()
                ];
            }
        }

        return [
            'processed' => $processedCount,
            'errors' => $errors,
            'success' => empty($errors)
        ];
    }
}