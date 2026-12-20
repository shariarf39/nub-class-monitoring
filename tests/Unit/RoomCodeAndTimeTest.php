<?php

namespace Tests\Unit;

use App\Support\RoomCode;
use App\Support\Time;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RoomCodeAndTimeTest extends TestCase
{
    public static function rooms(): array
    {
        return [
            ['401', '401', 'MB'],
            ['108-TB', '108', 'TB'],
            ['B003', 'B003', 'BASEMENT'],
            ['B-003(MB)', 'B003', 'BASEMENT'],
            ['406(LAB)', '406', 'MB'],
            ['412(LAB-EEE)', '412', 'MB'],
            ['419(PHYSICS-LAB)', '419', 'MB'],
            ["406\n(MB)", '406', 'MB'],
            ['606 (MB)', '606', 'MB'],
            ['SB-007(A)MB', 'SB007A', 'BASEMENT'],
            ['313(A)TB', '313A', 'TB'],
            ['107(TB)', '107', 'TB'],
        ];
    }

    #[DataProvider('rooms')]
    public function test_room_labels_are_normalised(string $label, string $number, string $building): void
    {
        $p = RoomCode::parse($label);
        $this->assertSame($number, $p['number']);
        $this->assertSame($building, $p['building']);
    }

    public function test_non_rooms_are_rejected(): void
    {
        $this->assertNull(RoomCode::parse('LAB'));
        $this->assertNull(RoomCode::parse('Total No. of Room'));
    }

    public function test_time_ranges(): void
    {
        $this->assertSame([480, 560], Time::parseRange('8:00 AM - 9:20 AM'));
        $this->assertSame([780, 860], Time::parseRange('1:00 PM - 2:20 PM'));
        $this->assertSame([580, 630], Time::parseRange('9:40- 10:30'));
        $this->assertSame([730, 780], Time::parseRange('12:10-1:00'));
        $this->assertSame([850, 900], Time::parseRange('2:10-3:00'));
        $this->assertSame([870, 930], Time::parseRange('2.30pm-3.30pm'));
        $this->assertNull(Time::parseRange('Course Code'));
    }
}
