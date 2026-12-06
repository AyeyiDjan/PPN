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
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150)->index();
            $table->string('nickname', 100)->nullable()->index();
            $table->string('photo_path', 255)->nullable();
            $table->string('photo_mime', 50)->nullable();
            $table->string('gender', 40)->nullable();
            $table->string('company', 150)->nullable()->index();
            $table->string('job_title', 150)->nullable();
            $table->date('birthday')->nullable()->index();
            $table->date('anniversary')->nullable();
            $table->text('bio')->nullable();
            $table->boolean('cadence_enabled')->default(true);
            $table->string('cadence_mode', 20)->default('circle_default');
            $table->unsignedSmallInteger('cadence_days')->nullable();
            $table->date('next_checkin_date')->nullable()->index();
            $table->timestamp('last_contacted_at')->nullable();
            $table->boolean('is_favorite')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('contact_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('type', 30)->default('Mobile');
            $table->string('number', 50)->index();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('contact_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('type', 30)->default('Personal');
            $table->string('address', 255)->index();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('contact_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('label', 30)->default('Home');
            $table->string('street', 255)->nullable();
            $table->string('city', 120)->nullable()->index();
            $table->string('state', 120)->nullable();
            $table->string('country', 120)->nullable()->index();
            $table->string('postal_code', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('contact_socials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('platform', 50);
            $table->string('url', 500);
            $table->timestamps();
        });

        Schema::create('contact_custom_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('value');
            $table->timestamps();

            $table->index(['contact_id', 'name']);
        });

        Schema::create('circle_contact', function (Blueprint $table) {
            $table->foreignId('circle_id')->constrained('circles')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->primary(['circle_id', 'contact_id']);
        });

        Schema::create('contact_tag', function (Blueprint $table) {
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->primary(['contact_id', 'tag_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contact_tag');
        Schema::dropIfExists('circle_contact');
        Schema::dropIfExists('contact_custom_attributes');
        Schema::dropIfExists('contact_socials');
        Schema::dropIfExists('contact_addresses');
        Schema::dropIfExists('contact_emails');
        Schema::dropIfExists('contact_phones');
        Schema::dropIfExists('contacts');
    }
};
