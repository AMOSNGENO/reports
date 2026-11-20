<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('branch')->index();
            $table->date('date');
            $table->decimal('gp', 14, 2)->default(0);
            $table->decimal('grand', 14, 2)->default(0);
            $table->decimal('banked', 14, 2)->default(0);
            $table->json('devices')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['branch', 'date']);
        });

        Schema::create('report_history', function (Blueprint $table) {
            $table->id();
            $table->string('branch');
            $table->date('date')->index();
            $table->decimal('previous_gp', 14, 2);
            $table->decimal('previous_grand', 14, 2);
            $table->decimal('previous_banked', 14, 2);
            $table->json('previous_devices')->nullable();
            $table->foreignId('changed_by')->constrained('users');
            $table->timestamp('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_history');
        Schema::dropIfExists('reports');
    }
};
