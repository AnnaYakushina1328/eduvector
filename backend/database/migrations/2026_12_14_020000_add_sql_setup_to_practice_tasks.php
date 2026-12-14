<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('practice_tasks',fn(Blueprint $t)=>$t->longText('sql_setup')->nullable()); }
    public function down(): void { Schema::table('practice_tasks',fn(Blueprint $t)=>$t->dropColumn('sql_setup')); }
};
