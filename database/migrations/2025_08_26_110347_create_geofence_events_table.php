<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('geofence_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->onDelete('cascade');
            $table->foreignId('geofence_id')->constrained()->onDelete('cascade');
            $table->enum('event_type', ['entered', 'exited']);
            $table->timestamp('event_time');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->json('unit_data')->nullable(); // Additional unit info at time of event
            $table->timestamps();
            
            $table->index(['unit_id', 'geofence_id', 'event_time']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('geofence_events');
    }
};