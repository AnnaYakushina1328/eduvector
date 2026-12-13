<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('material_attachments', function(Blueprint $t) { $t->id(); $t->foreignId('material_id')->constrained()->restrictOnDelete(); $t->string('name'); $t->string('path'); $t->string('extension', 16); $t->unsignedBigInteger('size'); $t->timestamps(); });
        Schema::create('material_views', function(Blueprint $t) { $t->id(); $t->foreignId('material_id')->constrained()->cascadeOnDelete(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->timestamp('viewed_at'); $t->unique(['material_id','user_id']); });
        Schema::create('practice_tasks', function(Blueprint $t) { $t->id(); $t->foreignId('material_id')->unique()->constrained()->restrictOnDelete(); $t->string('language',16); $t->text('starter'); $t->json('cases'); $t->timestamps(); });
        Schema::create('practice_submissions', function(Blueprint $t) { $t->id(); $t->foreignId('practice_task_id')->constrained()->restrictOnDelete(); $t->foreignId('user_id')->constrained()->restrictOnDelete(); $t->longText('code'); $t->string('status'); $t->unsignedTinyInteger('score')->nullable(); $t->text('feedback')->nullable(); $t->timestamps(); });
    }
    public function down(): void { foreach(['practice_submissions','practice_tasks','material_views','material_attachments'] as $name) Schema::dropIfExists($name); }
};
