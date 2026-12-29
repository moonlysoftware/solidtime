<?php

declare(strict_types=1);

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
        Schema::create('project_billable_rate_histories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('project_id');
            $table->foreign('project_id')
                ->references('id')
                ->on('projects')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            // Billable rate in cents per hour before "valid_until", null means the project had no own rate
            $table->integer('billable_rate')->unsigned()->nullable();
            // Exclusive, the current rate is stored in the project
            $table->dateTime('valid_until');
            $table->timestamps();
            $table->unique(['project_id', 'valid_until']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_billable_rate_histories');
    }
};
