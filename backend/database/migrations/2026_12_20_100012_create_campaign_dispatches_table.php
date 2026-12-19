<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('requested_by');
            $table->string('approved_revision', 64);
            $table->enum('status', ['queued', 'processing', 'completed', 'failed'])->default('queued');
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->unique('campaign_id', 'campaign_dispatches_campaign_unique');
            $table->index(['brand_id', 'status'], 'campaign_dispatches_brand_status_index');

            $table->foreign(['brand_id', 'campaign_id'], 'campaign_dispatches_brand_campaign_fk')
                ->references(['brand_id', 'id'])
                ->on('campaigns')
                ->restrictOnDelete();

            $table->foreign(['brand_id', 'requested_by'], 'campaign_dispatches_brand_requester_fk')
                ->references(['brand_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_dispatches');
    }
};
