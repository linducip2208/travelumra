<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL enum alignment for new status/channel values (no-op on SQLite).
        try {
            DB::statement("ALTER TABLE broadcasts MODIFY COLUMN channel ENUM('whatsapp','email','push_notification','all','internal') NOT NULL");
        } catch (\Throwable $e) {
            // SQLite/testing: kolom string biasa.
        }

        try {
            DB::statement("ALTER TABLE pilgrims MODIFY COLUMN marital_status ENUM('single','married','widowed','divorced') NULL");
        } catch (\Throwable $e) {
            // SQLite/testing: kolom string biasa.
        }

        try {
            DB::statement("ALTER TABLE bookings MODIFY COLUMN status ENUM('pending','pending_approval','dp_paid','confirmed','documents_complete','visa_processing','visa_approved','visa_rejected','ready_to_depart','departed','returned','cancelled','refunded') DEFAULT 'pending'");
        } catch (\Throwable $e) {
            // SQLite/testing: kolom string biasa.
        }
    }

    public function down(): void
    {
        // No-op: nilai enum lama tetap valid.
    }
};
