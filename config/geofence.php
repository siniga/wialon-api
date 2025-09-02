<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Email Notification Settings
    |--------------------------------------------------------------------------
    |
    | Configure email addresses to receive geofence alerts
    |
    */
    'email_notifications' => [
        // 'admin@example.com',
        // 'fleet@example.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook URLs
    |--------------------------------------------------------------------------
    |
    | External webhook URLs to send geofence events to
    |
    */
    'webhook_urls' => [
        // 'https://your-app.com/api/geofence-webhook',
        // 'https://hooks.zapier.com/hooks/catch/your-hook/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Slack Integration
    |--------------------------------------------------------------------------
    |
    | Slack webhook URL for sending alerts to Slack channels
    |
    */
    'slack_webhook' => env('GEOFENCE_SLACK_WEBHOOK'),

    /*
    |--------------------------------------------------------------------------
    | Real-time Broadcasting
    |--------------------------------------------------------------------------
    |
    | Settings for real-time event broadcasting to web interfaces
    |
    */
    'broadcasting' => [
        'enabled' => env('GEOFENCE_BROADCASTING_ENABLED', true),
        'channels' => [
            'global' => 'geofence-alerts',
            'unit_specific' => 'unit-{unit_id}',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Event Filtering
    |--------------------------------------------------------------------------
    |
    | Configure which events should trigger notifications
    |
    */
    'notification_filters' => [
        'events' => ['entered', 'exited'], // Which event types to notify about
        'units' => [], // Specific unit IDs (empty = all units)
        'geofences' => [], // Specific geofence IDs (empty = all geofences)
        'time_window' => 60, // Seconds to prevent duplicate notifications
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Security
    |--------------------------------------------------------------------------
    |
    | Security settings for incoming webhooks
    |
    */
    'webhook_security' => [
        'verify_signature' => env('WEBHOOK_VERIFY_SIGNATURE', false),
        'secret_key' => env('WEBHOOK_SECRET_KEY'),
        'allowed_ips' => [
            // Add Wialon server IPs here if needed
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Position Update Settings
    |--------------------------------------------------------------------------
    |
    | Configure real-time position update behavior
    |
    */
    'position_updates' => [
        'min_distance_meters' => 10, // Minimum distance change to trigger update
        'max_age_minutes' => 30, // Maximum age of position data to consider valid
        'batch_size' => 100, // Maximum units to process in one batch
    ],

];