<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Small, checkable steps of one idea (see docs/langkah/erd.md).
     */
    public function up(): void
    {
        Schema::create('idea_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_idea_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('done_at')->nullable(); // null = not done yet
            $table->timestamps();

            $table->unique(['project_idea_id', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idea_milestones');
    }
};
