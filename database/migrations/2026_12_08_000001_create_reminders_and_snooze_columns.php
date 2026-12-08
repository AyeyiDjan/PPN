<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('type', 40)->index();
            $table->string('title', 255);
            $table->date('remind_date')->index();
            $table->string('remind_time', 10)->nullable();
            $table->string('recurrence', 20)->default('none')->index();
            $table->json('lead_times')->nullable();
            $table->json('channels')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->date('snoozed_until')->nullable()->after('next_checkin_date')->index();
            $table->string('snooze_reason', 255)->nullable()->after('snoozed_until');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['snoozed_until']);
            $table->dropColumn(['snoozed_until', 'snooze_reason']);
        });

        Schema::dropIfExists('reminders');
    }
};
