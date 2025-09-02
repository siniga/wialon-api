<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('geofence_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('geofence_id')->constrained()->onDelete('cascade');
            $table->foreignId('unit_id')->constrained()->onDelete('cascade');
            $table->timestamp('entered_at')->useCurrent();
            $table->timestamps();

            $table->unique(['geofence_id', 'unit_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('geofence_units');
    }
};