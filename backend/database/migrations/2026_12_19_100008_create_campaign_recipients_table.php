<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('participant_id');
            $table->timestamps();

            $table->unique(['campaign_id', 'participant_id'], 'campaign_recipients_campaign_participant_unique');

            $table->foreign(['brand_id', 'campaign_id'], 'campaign_recipients_brand_campaign_fk')
                ->references(['brand_id', 'id'])
                ->on('campaigns')
                ->cascadeOnDelete();

            $table->foreign(['brand_id', 'participant_id'], 'campaign_recipients_brand_participant_fk')
                ->references(['brand_id', 'id'])
                ->on('participants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_recipients');
    }
};
