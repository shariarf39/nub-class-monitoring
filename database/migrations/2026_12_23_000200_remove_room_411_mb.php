<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 411 (MB), the NCPC-ICPC contest lab, is not a classroom and is removed from the system.
 * If anything was ever scheduled or booked in it, it is only deactivated so that history is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        $id = DB::table('rooms')->where('building', 'MB')->where('number', '411')->value('id');
        if (! $id) {
            return;
        }
        $used = DB::table('class_schedules')->where('room_id', $id)->exists()
            || DB::table('bookings')->where('room_id', $id)->exists()
            || DB::table('exam_schedules')->where('room_id', $id)->exists();
        DB::table('room_allocations')->where('room_id', $id)->delete();
        if ($used) {
            DB::table('rooms')->where('id', $id)->update(['is_active' => false, 'in_capacity' => false]);
        } else {
            DB::table('rooms')->where('id', $id)->delete();
        }
    }

    public function down(): void
    {
        // the room can be added again from Administration → Rooms
    }
};
