<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms that are not teaching rooms (for example the NCPC-ICPC contest lab, 411 MB) stay listed and
 * bookable but are left out of every capacity and idle figure and belong to no department.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->boolean('in_capacity')->default(true)->after('is_active');
        });

        $ids = DB::table('rooms')->where('building', 'MB')->where('number', '411')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('rooms')->whereIn('id', $ids)->update(['in_capacity' => false]);
            DB::table('room_allocations')->whereIn('room_id', $ids)->delete();
        }
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('in_capacity');
        });
    }
};
