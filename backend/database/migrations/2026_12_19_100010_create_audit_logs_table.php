<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();
            $table->unsignedBigInteger('admin_id');
            $table->string('tool_name');
            $table->json('arguments')->nullable();
            $table->json('result')->nullable();
            $table->enum('status', ['success', 'failed', 'rejected']);
            $table->timestamps();

            $table->index(['brand_id', 'created_at'], 'audit_logs_brand_created_at_index');
            $table->index(['brand_id', 'admin_id', 'created_at'], 'audit_logs_brand_admin_created_at_index');

            $table->foreign(['brand_id', 'admin_id'], 'audit_logs_brand_admin_fk')
                ->references(['brand_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
