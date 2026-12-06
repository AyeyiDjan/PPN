<?php

use App\Models\RelationshipType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('relationship_types', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30)->index();
            $table->string('forward_label', 80)->unique();
            $table->string('reciprocal_label', 80);
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $rows = [];
        foreach (RelationshipType::DEFAULT_TYPES as $index => $item) {
            $rows[] = [
                'category' => $item['category'],
                'forward_label' => $item['forward_label'],
                'reciprocal_label' => $item['reciprocal_label'],
                'is_system' => true,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('relationship_types')->insert($rows);

        Schema::create('relationships', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_owner_link')->default(false)->index();
            $table->foreignId('from_contact_id')->nullable()->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('to_contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('relationship_type_id')->nullable()->constrained('relationship_types')->nullOnDelete();
            $table->string('category', 30)->index();
            $table->string('label', 80);
            $table->string('reciprocal', 80);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['from_contact_id', 'to_contact_id']);
            $table->index(['is_owner_link', 'to_contact_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('relationships');
        Schema::dropIfExists('relationship_types');
    }
};
