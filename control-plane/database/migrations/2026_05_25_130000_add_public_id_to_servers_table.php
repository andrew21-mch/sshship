<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table): void {
            $table->string('public_id', 26)->nullable()->after('id');
        });

        foreach (DB::table('servers')->select('id')->whereNull('public_id')->orderBy('id')->cursor() as $server) {
            DB::table('servers')
                ->where('id', $server->id)
                ->update(['public_id' => (string) Str::ulid()]);
        }

        Schema::table('servers', function (Blueprint $table): void {
            $table->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropColumn('public_id');
        });
    }
};
