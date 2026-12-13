<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('practice_submissions',fn(Blueprint $t)=>$t->json('test_results')->nullable()); }
    public function down(): void { Schema::table('practice_submissions',fn(Blueprint $t)=>$t->dropColumn('test_results')); }
};
