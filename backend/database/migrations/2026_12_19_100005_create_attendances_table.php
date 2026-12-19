<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('event_id');
            $table->boolean('attended')->default(false);
            $table->timestamps();

            $table->unique(['participant_id', 'event_id'], 'attendances_participant_event_unique');

            $table->foreign(['brand_id', 'participant_id'], 'attendances_brand_participant_fk')
                ->references(['brand_id', 'id'])
                ->on('participants')
                ->cascadeOnDelete();

            $table->foreign(['brand_id', 'event_id'], 'attendances_brand_event_fk')
                ->references(['brand_id', 'id'])
                ->on('events')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
