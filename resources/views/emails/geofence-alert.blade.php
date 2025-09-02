<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Geofence Alert</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f8f9fa;
            margin: 0;
            padding: 0;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
        }
        .content {
            padding: 40px 30px;
        }
        .alert-box {
            background-color: #f8f9fa;
            border-left: 5px solid #28a745;
            padding: 20px;
            margin: 20px 0;
            border-radius: 0 5px 5px 0;
        }
        .alert-box.exit {
            border-left-color: #dc3545;
        }
        .alert-title {
            font-size: 18px;
            font-weight: 600;
            margin: 0 0 10px 0;
            color: #495057;
        }
        .alert-message {
            font-size: 16px;
            margin: 0;
            color: #6c757d;
        }
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        .details-table th,
        .details-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        .details-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }
        .location-link {
            display: inline-block;
            background-color: #007bff;
            color: white;
            padding: 10px 20px;
            text-decoration: none;
            border-radius: 5px;
            margin: 10px 0;
        }
        .location-link:hover {
            background-color: #0056b3;
        }
        .footer {
            background-color: #f8f9fa;
            padding: 20px 30px;
            text-align: center;
            color: #6c757d;
            font-size: 14px;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .status-entered {
            background-color: #d4edda;
            color: #155724;
        }
        .status-exited {
            background-color: #f8d7da;
            color: #721c24;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🚨 Geofence Alert</h1>
        </div>
        
        <div class="content">
            <div class="alert-box {{ $event_type === 'exited' ? 'exit' : '' }}">
                <div class="alert-title">
                    {{ $event_type === 'entered' ? '✅' : '❌' }} 
                    {{ ucfirst($event_type) }} Alert
                </div>
                <div class="alert-message">
                    {{ $message }}
                </div>
            </div>

            <table class="details-table">
                <tr>
                    <th>Unit</th>
                    <td>{{ $unit_name }}</td>
                </tr>
                <tr>
                    <th>Geofence</th>
                    <td>{{ $geofence_name }}</td>
                </tr>
                <tr>
                    <th>Action</th>
                    <td>
                        <span class="status-badge status-{{ $event_type }}">
                            {{ ucfirst($event_type) }}
                        </span>
                    </td>
                </tr>
                <tr>
                    <th>Time</th>
                    <td>{{ $event_time }}</td>
                </tr>
                <tr>
                    <th>Location</th>
                    <td>
                        {{ number_format($latitude, 6) }}, {{ number_format($longitude, 6) }}
                        <br>
                        <a href="https://www.google.com/maps?q={{ $latitude }},{{ $longitude }}" class="location-link" target="_blank">
                            📍 View on Google Maps
                        </a>
                    </td>
                </tr>
            </table>

            <div style="background-color: #e9ecef; padding: 15px; border-radius: 5px; margin: 20px 0;">
                <strong>📋 What this means:</strong><br>
                @if($event_type === 'entered')
                    The unit <strong>{{ $unit_name }}</strong> has entered the designated area 
                    <strong>{{ $geofence_name }}</strong>. This may require attention depending on your 
                    operational procedures.
                @else
                    The unit <strong>{{ $unit_name }}</strong> has left the designated area 
                    <strong>{{ $geofence_name }}</strong>. Please verify this movement was authorized.
                @endif
            </div>
        </div>

        <div class="footer">
            <p>
                This is an automated geofence alert from your fleet tracking system.<br>
                Time sent: {{ now()->format('Y-m-d H:i:s T') }}
            </p>
            <p style="font-size: 12px; margin-top: 10px;">
                If you need to modify alert settings or have questions, please contact your system administrator.
            </p>
        </div>
    </div>
</body>
</html>