<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $branch = DB::table('branches')->where('code', 'VIL')->first();
        if (!$branch) return;

        $aliases = json_decode($branch->aliases, true) ?: [];
        $aliases = array_values(array_unique([...$aliases, 'Village Market']));

        DB::table('branches')->where('id', $branch->id)->update([
            'aliases' => json_encode($aliases),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $branch = DB::table('branches')->where('code', 'VIL')->first();
        if (!$branch) return;

        $aliases = json_decode($branch->aliases, true) ?: [];
        $aliases = array_values(array_filter($aliases, fn ($alias) => $alias !== 'Village Market'));

        DB::table('branches')->where('id', $branch->id)->update([
            'aliases' => json_encode($aliases),
            'updated_at' => now(),
        ]);
    }
};
