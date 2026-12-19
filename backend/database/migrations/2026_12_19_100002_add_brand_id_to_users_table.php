<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('brand_id')
                ->after('id')
                ->constrained('brands')
                ->restrictOnDelete();

            // Supporting composite key for cross-brand FK enforcement in campaigns and audit_logs
            $table->unique(['brand_id', 'id'], 'users_brand_id_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['brand_id']);
            $table->dropUnique('users_brand_id_id_unique');
            $table->dropColumn('brand_id');
        });
    }
};
