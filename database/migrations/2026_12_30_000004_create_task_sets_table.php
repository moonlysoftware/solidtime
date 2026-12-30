<?php

declare(strict_types=1);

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
        Schema::create('task_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 255);
            // Whether new projects use this task set, unless another one is chosen
            $table->boolean('is_default')->default(false);
            // Ordered list of objects with "name" and "estimated_time" (in seconds or null)
            $table->jsonb('tasks');
            $table->uuid('organization_id');
            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        // An organization has at most one default task set
        DB::statement('CREATE UNIQUE INDEX task_sets_default_unique ON task_sets (organization_id) WHERE is_default');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_sets');
    }
};
