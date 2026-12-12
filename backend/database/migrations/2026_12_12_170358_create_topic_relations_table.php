<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prerequisite_id')->constrained('topics')->cascadeOnDelete();
            $table->unique(['topic_id','prerequisite_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_relations');
    }
};
