<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('title', 160)->default('New conversation');
            $table->json('context')->nullable();
            $table->string('processing_request_id', 64)->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['brand_id', 'user_id', 'last_message_at'], 'conversations_brand_user_activity_index');

            $table->foreign(['brand_id', 'user_id'], 'conversations_brand_user_fk')
                ->references(['brand_id', 'id'])
                ->on('users')
                ->cascadeOnDelete();
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')
                ->constrained('conversations')
                ->cascadeOnDelete();
            $table->enum('role', ['user', 'assistant', 'tool']);
            $table->text('content')->nullable();
            $table->json('tool_calls')->nullable();
            $table->string('tool_call_id', 100)->nullable();
            $table->string('client_message_id', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id'], 'conversation_messages_conv_id_index');
            $table->unique(['conversation_id', 'client_message_id'], 'conversation_messages_client_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
