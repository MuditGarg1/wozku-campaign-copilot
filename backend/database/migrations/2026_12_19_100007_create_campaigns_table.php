<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();
            $table->unsignedBigInteger('created_by');
            $table->string('name');
            $table->string('subject');
            $table->text('message');
            $table->enum('status', ['draft', 'approved', 'sent'])->default('draft');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['brand_id', 'status'], 'campaigns_brand_status_index');
            $table->index(['brand_id', 'created_at'], 'campaigns_brand_created_at_index');
            $table->unique(['brand_id', 'id'], 'campaigns_brand_id_id_unique');

            $table->foreign(['brand_id', 'created_by'], 'campaigns_brand_creator_fk')
                ->references(['brand_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(['brand_id', 'approved_by'], 'campaigns_brand_approver_fk')
                ->references(['brand_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
