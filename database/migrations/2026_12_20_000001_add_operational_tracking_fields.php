<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            if (! Schema::hasColumn('check_ins', 'documents_verified')) {
                $table->boolean('documents_verified')->default(false);
            }
            if (! Schema::hasColumn('check_ins', 'baggage_weight_kg')) {
                $table->decimal('baggage_weight_kg', 5, 2)->nullable();
            }
            if (! Schema::hasColumn('check_ins', 'boarding_pass_number')) {
                $table->string('boarding_pass_number', 50)->nullable();
            }
        });

        // MySQL enum existing: tambahkan status 'returned'.
        try {
            DB::statement("ALTER TABLE equipment_pilgrim MODIFY COLUMN status ENUM('allocated','picked_up','returned') NOT NULL DEFAULT 'allocated'");
        } catch (\Throwable $e) {
            // SQLite/testing: enum varchar/check; migration asli sudah diperbarui.
        }

        Schema::table('equipment_pilgrim', function (Blueprint $table) {
            if (! Schema::hasColumn('equipment_pilgrim', 'returned_at')) {
                $table->timestamp('returned_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            foreach (['documents_verified', 'baggage_weight_kg', 'boarding_pass_number'] as $col) {
                if (Schema::hasColumn('check_ins', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('equipment_pilgrim', function (Blueprint $table) {
            if (Schema::hasColumn('equipment_pilgrim', 'returned_at')) {
                $table->dropColumn('returned_at');
            }
        });
    }
};
