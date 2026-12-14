<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('materials', fn(Blueprint $t)=>$t->timestamp('due_at')->nullable());
        Schema::create('practice_drafts', function(Blueprint $t){$t->foreignId('material_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->longText('code');$t->timestamps();$t->primary(['material_id','user_id']);});
        Schema::create('learning_notices', function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('material_id')->constrained()->cascadeOnDelete();$t->string('message');$t->timestamp('read_at')->nullable();$t->timestamp('created_at');$t->index(['user_id','read_at']);});
    }
    public function down(): void {Schema::dropIfExists('learning_notices');Schema::dropIfExists('practice_drafts');Schema::table('materials',fn(Blueprint $t)=>$t->dropColumn('due_at'));}
};
