<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();
            $table->string('title');
            $table->date('date');
            $table->timestamps();

            $table->index(['brand_id', 'date'], 'events_brand_date_index');
            $table->unique(['brand_id', 'id'], 'events_brand_id_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
