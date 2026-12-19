<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('conversation_id')->nullable()->after('admin_id');
            $table->unsignedBigInteger('campaign_id')->nullable()->after('conversation_id');
            $table->string('request_id', 64)->nullable()->after('campaign_id');
            $table->string('tool_call_id', 100)->nullable()->after('request_id');
            $table->enum('action_source', ['ai_tool', 'administrator_action', 'background_queue'])
                ->default('ai_tool')
                ->after('tool_name');
            $table->unsignedInteger('duration_ms')->nullable()->after('status');
            $table->string('error_code', 80)->nullable()->after('duration_ms');

            $table->index(['brand_id', 'tool_name', 'status'], 'audit_logs_brand_tool_status_index');
            $table->index(['brand_id', 'action_source', 'created_at'], 'audit_logs_brand_source_created_index');
            $table->index(['brand_id', 'campaign_id'], 'audit_logs_brand_campaign_index');
            $table->index(['brand_id', 'conversation_id'], 'audit_logs_brand_conversation_index');
            $table->index('request_id', 'audit_logs_request_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_brand_tool_status_index');
            $table->dropIndex('audit_logs_brand_source_created_index');
            $table->dropIndex('audit_logs_brand_campaign_index');
            $table->dropIndex('audit_logs_brand_conversation_index');
            $table->dropIndex('audit_logs_request_id_index');

            $table->dropColumn([
                'conversation_id',
                'campaign_id',
                'request_id',
                'tool_call_id',
                'action_source',
                'duration_ms',
                'error_code',
            ]);
        });
    }
};
