<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'member_team_preference')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('member_team_preference', 24)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'member_team_preference')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('member_team_preference');
            });
        }
    }
};
