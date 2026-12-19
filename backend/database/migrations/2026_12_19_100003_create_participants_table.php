<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();
            $table->string('name');
            $table->string('email');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['brand_id', 'email'], 'participants_brand_email_unique');
            $table->unique(['brand_id', 'id'], 'participants_brand_id_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
    }
};
