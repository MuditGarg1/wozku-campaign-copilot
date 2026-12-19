<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('participant_id');
            $table->timestamp('delivered_at');
            $table->timestamps();

            $table->unique(['campaign_id', 'participant_id'], 'campaign_deliveries_campaign_participant_unique');

            $table->foreign(['campaign_id', 'participant_id'], 'campaign_deliveries_recipient_fk')
                ->references(['campaign_id', 'participant_id'])
                ->on('campaign_recipients')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_deliveries');
    }
};
