<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->date('report_date');
            $table->json('recipients');
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['branch_id', 'report_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_reminder_logs');
    }
};
