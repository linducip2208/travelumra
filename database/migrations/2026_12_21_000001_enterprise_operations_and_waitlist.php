<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->default('other'); // airline, hotel, transport, visa, catering, other
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account')->nullable();
            $table->string('bank_holder')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (! Schema::hasColumn('expenses', 'supplier_id')) {
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            }
        });

        Schema::table('clusters', function (Blueprint $table) {
            if (! Schema::hasColumn('clusters', 'tour_leader_id')) {
                $table->foreignId('tour_leader_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        Schema::create('cluster_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cluster_id')->constrained('clusters')->cascadeOnDelete();
            $table->string('title');
            $table->string('category')->default('operasional');
            $table->boolean('is_done')->default(false);
            $table->date('due_date')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['cluster_id', 'is_done']);
        });

        Schema::create('booking_waitlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('waiting'); // waiting, contacted, converted, cancelled
            $table->timestamps();
            $table->index(['package_id', 'status']);
            $table->unique(['package_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_waitlists');
        Schema::dropIfExists('cluster_checklists');

        Schema::table('clusters', function (Blueprint $table) {
            if (Schema::hasColumn('clusters', 'tour_leader_id')) {
                $table->dropConstrainedForeignId('tour_leader_id');
            }
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (Schema::hasColumn('expenses', 'supplier_id')) {
                $table->dropConstrainedForeignId('supplier_id');
            }
        });

        Schema::dropIfExists('suppliers');
    }
};
