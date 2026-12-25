<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_documents', function (Blueprint $table): void {
            $table->uuid('inventory_processing_token')
                ->nullable()
                ->after('inventory_processing_started_at')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_documents', function (Blueprint $table): void {
            $table->dropIndex(['inventory_processing_token']);
            $table->dropColumn('inventory_processing_token');
        });
    }
};
