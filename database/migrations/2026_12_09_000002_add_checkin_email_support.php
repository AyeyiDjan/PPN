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
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('next_checkin_time', 10)->nullable()->after('next_checkin_date');
        });

        Schema::create('checkin_email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('period_key', 32);
            $table->string('dedup_key', 120)->unique();
            $table->string('recipient_email', 255);
            $table->string('status', 20)->default('sent');
            $table->timestamp('sent_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['kind', 'period_key', 'status'], 'checkin_email_logs_lookup_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('checkin_email_logs');

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('next_checkin_time');
        });
    }
};

