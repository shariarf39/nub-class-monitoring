<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\ImportBatch;
use App\Models\Room;
use App\Models\Semester;
use App\Models\User;
use App\Support\Days;
use App\Support\RoomCode;
use App\Support\Time;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Bulk routine importer. Understands three layouts:
 *  - grid   : CSE style. Day header rows (SATURDAY …), a slot header row ("8:00 AM - 9:20 AM" …),
 *             a "Course Code | Section | Faculty" row, then one row per room.
 *  - period : ECSE style. Header "Room | 8:00-8:50 | 8:50-9:40 …", cells "CSE 4351-9B\n#FZA",
 *             merged cells = multi-period classes, "Odd (w1,w3)/Even (w2,w4)" rows for labs.
 *  - flat   : one class per row (day, start_time, end_time, room, course_code, section, faculty,
 *             class_type, week_pattern).
 */
class RoutineImporter
{
    /** @var string[] */
    private array $warnings = [];

    private int $skipped = 0;

    /** @var array<string, Room> */
    private array $roomCache = [];

    public function import(
        string $path,
        string $originalName,
        Semester $semester,
        Department $department,
        string $format = 'auto',
        ?string $dayOverride = null,
        bool $replace = false,
        ?User $user = null,
    ): ImportBatch {
        $this->warnings = [];
        $this->skipped = 0;

        $entries = $this->parse($path, $format, $dayOverride, $detected);

        if (! $entries) {
            throw new RuntimeException('No classes were found in the file. '.implode(' ', array_slice($this->warnings, 0, 5)));
        }

        return DB::transaction(function () use ($entries, $originalName, $semester, $department, $detected, $dayOverride, $replace, $user) {
            if ($replace) {
                $deleted = ClassSchedule::where('semester_id', $semester->id)
                    ->where('department_id', $department->id)->delete();
                if ($deleted) {
                    $this->warnings[] = "Replaced {$deleted} existing {$department->code} classes of {$semester->name}.";
                }
            }

            $batch = ImportBatch::create([
                'semester_id' => $semester->id,
                'department_id' => $department->id,
                'user_id' => $user?->id,
                'format' => $detected,
                'filename' => $originalName,
                'day_override' => $dayOverride,
            ]);

            $seen = [];
            $rows = [];
            $now = now();
            foreach ($entries as $e) {
                $room = $this->resolveRoom($e['room'], $e['is_lab'] ?? false);
                if (! $room) {
                    $this->skip("{$e['ref']}: room \"{$e['room']}\" not recognised.");
                    continue;
                }
                $key = implode('|', [$e['day'], $room->id, $e['start'], $e['end'], $e['course'], $e['section'], $e['week']]);
                if (isset($seen[$key])) {
                    continue; // duplicate cell
                }
                $seen[$key] = true;

                $isLab = $room->type === 'lab' || ($e['is_lab'] ?? false) || $e['week'] !== 'all';
                $rows[] = [
                    'semester_id' => $semester->id,
                    'department_id' => $department->id,
                    'room_id' => $room->id,
                    'day' => $e['day'],
                    'start_time' => Time::fromMinutes($e['start']),
                    'end_time' => Time::fromMinutes($e['end']),
                    'course_code' => mb_substr($e['course'], 0, 30),
                    'section' => $e['section'] !== '' ? mb_substr($e['section'], 0, 20) : null,
                    'faculty' => $e['faculty'] !== '' ? mb_substr($e['faculty'], 0, 60) : null,
                    'class_type' => $e['type'] ?? ($isLab ? 'lab' : 'theory'),
                    'week_pattern' => $e['week'],
                    'import_batch_id' => $batch->id,
                    'created_by' => $user?->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                ClassSchedule::insert($chunk);
            }

            $this->reportClashes($semester, $batch);

            $batch->update([
                'rows_imported' => count($rows),
                'rows_skipped' => $this->skipped,
                'warnings' => array_slice($this->warnings, 0, 300),
            ]);

            return $batch;
        });
    }

    /** Parse only (no DB writes) — returns normalised entries. */
    public function parse(string $path, string $format = 'auto', ?string $dayOverride = null, ?string &$detected = null): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('File not found.');
        }
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false); // we need merged-cell information
        $book = $reader->load($path);

        $entries = [];
        $detected = null;
        foreach ($book->getWorksheetIterator() as $sheet) {
            $grid = $this->sheetToArray($sheet);
            if (! $grid['cells']) {
                continue;
            }
            $sheetFormat = $format === 'auto' ? $this->detectFormat($grid) : $format;
            if (! $sheetFormat) {
                $this->warnings[] = "Sheet \"{$sheet->getTitle()}\": layout not recognised, skipped.";
                continue;
            }
            $detected ??= $sheetFormat;
            $label = $sheet->getTitle();
            $found = match ($sheetFormat) {
                'grid' => $this->parseGrid($grid, $label),
                'period' => $this->parsePeriod($grid, $label, $dayOverride),
                'flat' => $this->parseFlat($grid, $label, $dayOverride),
                default => [],
            };
            $entries = array_merge($entries, $found);
        }

        return $entries;
    }

    public function warnings(): array
    {
        return $this->warnings;
    }

    // ------------------------------------------------------------------ sheet helpers

    /** @return array{cells: array<int, array<int, string>>, merge: array<string, array{0:int,1:int,2:int,3:int}>, maxRow:int, maxCol:int} */
    private function sheetToArray(Worksheet $sheet): array
    {
        $cells = [];
        $maxRow = 0;
        $maxCol = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $r = $row->getRowIndex();
            $it = $row->getCellIterator();
            $it->setIterateOnlyExistingCells(true);
            foreach ($it as $cell) {
                $v = $cell->getValue();
                if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $v = $v->getPlainText();
                } elseif (is_string($v) && str_starts_with($v, '=')) {
                    try {
                        $v = $cell->getCalculatedValue();
                    } catch (\Throwable) {
                        $v = null;
                    }
                } elseif (is_float($v) || is_int($v)) {
                    $fmt = $cell->getStyle()->getNumberFormat()->getFormatCode();
                    if ((float) $v < 1 && (float) $v > 0 && preg_match('/[hH]/', (string) $fmt)) {
                        $v = Time::fromMinutes((int) round((float) $v * 1440));
                    }
                }
                if ($v === null) {
                    continue;
                }
                $v = trim(str_replace("\r", '', (string) $v));
                if ($v === '') {
                    continue;
                }
                $c = Coordinate::columnIndexFromString($cell->getColumn());
                $cells[$r][$c] = $v;
                $maxRow = max($maxRow, $r);
                $maxCol = max($maxCol, $c);
            }
        }

        // map every cell of a merged range to [topRow, leftCol, bottomRow, rightCol]
        $merge = [];
        foreach ($sheet->getMergeCells() as $range) {
            [[$c1, $r1], [$c2, $r2]] = Coordinate::rangeBoundaries($range);
            if (($r2 - $r1 + 1) * ($c2 - $c1 + 1) > 400) {
                continue; // banner/title, not useful
            }
            for ($r = $r1; $r <= $r2; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    $merge["$r:$c"] = [$r1, $c1, $r2, $c2];
                }
            }
        }

        return ['cells' => $cells, 'merge' => $merge, 'maxRow' => $maxRow, 'maxCol' => $maxCol];
    }

    private function val(array $grid, int $r, int $c, bool $followMerge = false): string
    {
        $v = $grid['cells'][$r][$c] ?? '';
        if ($v === '' && $followMerge && isset($grid['merge']["$r:$c"])) {
            [$r1, $c1] = $grid['merge']["$r:$c"];
            $v = $grid['cells'][$r1][$c1] ?? '';
        }
        return $v;
    }

    private function detectFormat(array $grid): ?string
    {
        foreach (array_slice($grid['cells'], 0, 25, true) as $r => $row) {
            $headers = array_map(fn ($v) => $this->headerKey($v), $row);
            if ((in_array('course_code', $headers) || in_array('course', $headers)) && in_array('room', $headers) && in_array('day', $headers)) {
                return 'flat';
            }
            $times = array_filter($row, fn ($v) => Time::parseRange($v) !== null);
            if (count($times) >= 2) {
                $hasAmPm = (bool) array_filter($times, fn ($v) => preg_match('/[AP]M/i', $v));
                $next = implode(' ', $grid['cells'][$r + 1] ?? []);
                if ($hasAmPm || stripos($next, 'course') !== false) {
                    return 'grid';
                }
                return 'period';
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ GRID (CSE)

    private function parseGrid(array $grid, string $sheet): array
    {
        $entries = [];
        $day = null;
        $slots = []; // col => [start, end]
        $dayNames = array_map('strtoupper', Days::ALL);

        foreach ($grid['cells'] as $r => $row) {
            // day header row?
            $dayCell = null;
            foreach ($row as $v) {
                if (in_array(strtoupper(trim($v)), $dayNames, true)) {
                    $dayCell = Days::parse($v);
                    break;
                }
            }
            if ($dayCell && count($row) <= 2) {
                $day = $dayCell;
                continue;
            }

            // slot header row?
            $times = [];
            foreach ($row as $c => $v) {
                if ($range = Time::parseRange($v)) {
                    $times[$c] = $range;
                }
            }
            if (count($times) >= 2) {
                $slots = $times;
                ksort($slots);
                continue;
            }

            $first = $row[1] ?? '';
            if (stripos(implode(' ', $row), 'course code') !== false) {
                continue;
            }
            if (! $day || ! $slots || $first === '') {
                continue;
            }
            $room = RoomCode::parse($first);
            if (! $room) {
                continue;
            }

            $slotCols = array_keys($slots);
            foreach ($slotCols as $i => $c) {
                $course = $this->val($grid, $r, $c);
                if ($course === '') {
                    continue;
                }
                $section = $this->val($grid, $r, $c + 1);
                $faculty = $this->val($grid, $r, $c + 2);
                $code = $this->normalizeCourse($course);
                if (! $code) {
                    $this->skip("{$sheet}!".Coordinate::stringFromColumnIndex($c)."$r: \"{$course}\" is not a course code.");
                    continue;
                }
                [$start, $end] = $slots[$c];
                // class merged across several slots
                if (isset($grid['merge']["$r:$c"])) {
                    $rightCol = $grid['merge']["$r:$c"][3];
                    foreach ($slotCols as $j => $c2) {
                        if ($j > $i && $c2 <= $rightCol) {
                            $end = $slots[$c2][1];
                        }
                    }
                }
                $entries[] = [
                    'ref' => "{$sheet}!".Coordinate::stringFromColumnIndex($c).$r,
                    'day' => $day,
                    'start' => $start,
                    'end' => $end,
                    'room' => $first,
                    'is_lab' => $room['is_lab'],
                    'course' => $code,
                    'section' => $this->cleanSection($section),
                    'faculty' => $this->cleanFaculty($faculty),
                    'week' => 'all',
                ];
            }
        }

        if (! $entries) {
            $this->warnings[] = "Sheet \"{$sheet}\": no classes found in grid layout.";
        }

        return $entries;
    }

    // ------------------------------------------------------------------ PERIOD (ECSE)

    private function parsePeriod(array $grid, string $sheet, ?string $dayOverride): array
    {
        $entries = [];
        $periods = [];
        $day = $dayOverride;
        $dayNames = array_map('strtoupper', Days::ALL);
        $stop = false;

        foreach ($grid['cells'] as $r => $row) {
            if ($stop) {
                break;
            }
            foreach ($row as $v) {
                if (in_array(strtoupper(trim($v)), $dayNames, true) && count($row) <= 2) {
                    $day = Days::parse($v);
                    continue 2;
                }
            }
            $times = [];
            foreach ($row as $c => $v) {
                if ($c > 1 && ($range = Time::parseRange($v))) {
                    $times[$c] = $range;
                }
            }
            if (count($times) >= 3) {
                if ($periods) {
                    $stop = true; // a second time header (e.g. online classes table) ends the room grid
                    break;
                }
                $periods = $times;
                ksort($periods);
                continue;
            }
            if (! $periods) {
                continue;
            }

            $roomLabel = $this->val($grid, $r, 1, true);
            $first = strtolower($this->val($grid, $r, 1));
            if (str_contains($first, 'online')) {
                break;
            }
            $room = RoomCode::parse($roomLabel);
            if (! $room) {
                continue;
            }
            if (! $day) {
                throw new RuntimeException('This routine has no day names. Please choose the day the routine is for (e.g. Friday for ECSE).');
            }

            $week = 'all';
            $b = strtolower($this->val($grid, $r, 2));
            if (str_contains($b, 'odd')) {
                $week = 'odd';
            } elseif (str_contains($b, 'even')) {
                $week = 'even';
            }

            $periodCols = array_keys($periods);
            foreach ($periodCols as $i => $c) {
                // skip cells that are the continuation of a merged range
                if (isset($grid['merge']["$r:$c"])) {
                    [$mr, $mc] = $grid['merge']["$r:$c"];
                    if ($mr !== $r || $mc !== $c) {
                        continue;
                    }
                }
                $text = $this->val($grid, $r, $c);
                if ($text === '' || stripos($text, 'not available') !== false) {
                    continue;
                }
                $parsed = $this->parseCourseCell($text);
                if (! $parsed) {
                    $this->skip("{$sheet}!".Coordinate::stringFromColumnIndex($c)."$r: could not read \"".str_replace("\n", ' ', $text).'".');
                    continue;
                }
                // a merged cell covers several periods; split it where the periods are not back to back
                // (e.g. 12:10-1:00 and 2:10-3:00 sit side by side with the Jumu'ah break between them)
                $runs = [[$periods[$c][0], $periods[$c][1]]];
                if (isset($grid['merge']["$r:$c"])) {
                    $rightCol = $grid['merge']["$r:$c"][3];
                    foreach ($periodCols as $j => $c2) {
                        if ($j > $i && $c2 <= $rightCol) {
                            [$ps, $pe] = $periods[$c2];
                            $last = count($runs) - 1;
                            if (Time::toMinutes($ps) - Time::toMinutes($runs[$last][1]) > 10) {
                                $runs[] = [$ps, $pe];
                            } else {
                                $runs[$last][1] = $pe;
                            }
                        }
                    }
                }
                foreach ($runs as [$start, $end]) {
                    $entries[] = [
                        'ref' => "{$sheet}!".Coordinate::stringFromColumnIndex($c).$r,
                        'day' => $day,
                        'start' => $start,
                        'end' => $end,
                        'room' => $roomLabel,
                        'is_lab' => $room['is_lab'] || $week !== 'all',
                        'course' => $parsed['course'],
                        'section' => $parsed['section'],
                        'faculty' => $parsed['faculty'],
                        'week' => $week,
                    ];
                }
            }
        }

        if (! $entries) {
            $this->warnings[] = "Sheet \"{$sheet}\": no classes found in period layout.";
        }

        return $entries;
    }

    // ------------------------------------------------------------------ FLAT

    private function parseFlat(array $grid, string $sheet, ?string $dayOverride): array
    {
        $entries = [];
        $map = null;
        foreach ($grid['cells'] as $r => $row) {
            if ($map === null) {
                $headers = array_map(fn ($v) => $this->headerKey($v), $row);
                if (in_array('room', $headers) && (in_array('course_code', $headers) || in_array('course', $headers))) {
                    $map = array_flip(array_filter($headers));
                }
                continue;
            }
            $get = function (string ...$keys) use ($map, $grid, $r): string {
                foreach ($keys as $k) {
                    if (isset($map[$k])) {
                        return $this->val($grid, $r, $map[$k]);
                    }
                }
                return '';
            };

            $ref = "{$sheet}!row {$r}";
            $roomLabel = $get('room');
            $course = $get('course_code', 'course');
            if ($roomLabel === '' && $course === '') {
                continue;
            }
            $day = Days::parse($get('day')) ?? $dayOverride;
            $start = Time::normalize($get('start_time', 'start'));
            $end = Time::normalize($get('end_time', 'end'));
            if ((! $start || ! $end) && ($range = Time::parseRange($get('time', 'slot')))) {
                [$start, $end] = [Time::fromMinutes($range[0]), Time::fromMinutes($range[1])];
            }
            $code = $this->normalizeCourse($course);
            if (! $day || ! $start || ! $end || ! $code || ! RoomCode::parse($roomLabel)) {
                $this->skip("{$ref}: missing/invalid day, time, room or course.");
                continue;
            }
            $s = Time::toMinutes($start);
            $e = Time::toMinutes($end);
            if ($e <= $s) {
                $this->skip("{$ref}: end time must be after start time.");
                continue;
            }
            $week = strtolower($get('week_pattern', 'week'));
            $type = strtolower($get('class_type', 'type'));
            $entries[] = [
                'ref' => $ref,
                'day' => $day,
                'start' => $s,
                'end' => $e,
                'room' => $roomLabel,
                'is_lab' => str_contains($type, 'lab'),
                'type' => str_contains($type, 'lab') ? 'lab' : ($type !== '' ? 'theory' : null),
                'course' => $code,
                'section' => $this->cleanSection($get('section')),
                'faculty' => $this->cleanFaculty($get('faculty', 'teacher')),
                'week' => in_array($week, ['odd', 'even']) ? $week : 'all',
            ];
        }
        if ($map === null) {
            $this->warnings[] = "Sheet \"{$sheet}\": header row (day, start_time, end_time, room, course_code …) not found.";
        }
        return array_map(function ($e) {
            if (($e['type'] ?? null) === null) {
                unset($e['type']);
            }
            return $e;
        }, $entries);
    }

    // ------------------------------------------------------------------ value helpers

    private function headerKey(string $v): string
    {
        $k = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $v), '_'));
        return match ($k) {
            'course_code', 'coursecode', 'code' => 'course_code',
            'course', 'course_title', 'subject' => 'course',
            'start', 'start_time', 'from' => 'start_time',
            'end', 'end_time', 'to' => 'end_time',
            'room', 'room_no', 'room_number', 'classroom' => 'room',
            'faculty', 'teacher', 'instructor', 'faculty_initial' => 'faculty',
            'week', 'week_pattern', 'odd_even' => 'week_pattern',
            'type', 'class_type' => 'class_type',
            'time', 'slot', 'time_slot' => 'time',
            default => $k,
        };
    }

    /** "CSE4351 ", "cse 4351", "CSE-4351" → "CSE 4351" */
    private function normalizeCourse(string $v): ?string
    {
        $v = strtoupper(trim($v));
        if (preg_match('/^([A-Z]{2,5})\s*-?\s*(\d{3,4}[A-Z]?)\b/', $v, $m)) {
            return $m[1].' '.$m[2];
        }
        return null;
    }

    /** "CSE 4351-9B\n#FZA", "CSE 3230 – 7C | #SYR", "CSE 1101-Extra #NN" */
    private function parseCourseCell(string $text): ?array
    {
        $t = preg_replace('/[\x{2010}-\x{2015}\x{FFFD}]/u', '-', $text);
        $faculty = '';
        if (preg_match('/#\s*([A-Za-z.]{1,8})/', $t, $m)) {
            $faculty = strtoupper($m[1]);
            $t = str_replace($m[0], '', $t);
        }
        $t = trim(preg_replace('/\s+/', ' ', str_replace(['|', '#'], ' ', $t)));
        if (! preg_match('/^([A-Z]{2,5})\s*-?\s*(\d{3,4}[A-Z]?)\s*(?:-\s*)?(.*)$/i', $t, $m)) {
            return null;
        }
        return [
            'course' => strtoupper($m[1]).' '.strtoupper($m[2]),
            'section' => $this->cleanSection($m[3] ?? ''),
            'faculty' => $faculty,
        ];
    }

    private function cleanSection(string $v): string
    {
        $v = trim(preg_replace('/^(sec(tion)?\.?)\s*/i', '', trim($v)), " -\t\n");
        $v = preg_replace('/\(GCR.*$/i', '', $v);
        return trim($v);
    }

    private function cleanFaculty(string $v): string
    {
        return strtoupper(trim(str_replace('#', '', $v)));
    }

    private function skip(string $msg): void
    {
        $this->skipped++;
        $this->warnings[] = $msg;
    }

    private function resolveRoom(string $label, bool $isLab): ?Room
    {
        $p = RoomCode::parse($label);
        if (! $p) {
            return null;
        }
        if (isset($this->roomCache[$p['code']])) {
            return $this->roomCache[$p['code']];
        }
        $room = Room::where('building', $p['building'])->where('number', $p['number'])->first();
        if (! $room && ! $p['explicit']) {
            // "318" written without building: use the only room with that number, if unambiguous
            $matches = Room::where('number', $p['number'])->get();
            if ($matches->count() === 1) {
                $room = $matches->first();
                $this->warnings[] = "Room \"{$label}\" has no building in the file; matched to {$room->label()}.";
            }
        }
        if (! $room) {
            $room = Room::create([
                'number' => $p['number'],
                'building' => $p['building'],
                'type' => $isLab ? 'lab' : 'classroom',
                'notes' => 'Auto-created by routine import — please set capacity.',
            ]);
            $this->warnings[] = "Room {$room->label()} was not in the room list and has been created (please set its capacity).";
        }
        return $this->roomCache[$p['code']] = $room;
    }

    /** Warn about room double-bookings involving the newly imported classes. */
    private function reportClashes(Semester $semester, ImportBatch $batch): void
    {
        $rows = DB::table('class_schedules as a')
            ->join('class_schedules as b', function ($j) {
                $j->on('a.room_id', '=', 'b.room_id')->on('a.day', '=', 'b.day')
                    ->on('a.semester_id', '=', 'b.semester_id')
                    ->whereColumn('a.id', '<', 'b.id')
                    ->whereColumn('a.start_time', '<', 'b.end_time')
                    ->whereColumn('a.end_time', '>', 'b.start_time');
            })
            ->join('rooms', 'rooms.id', '=', 'a.room_id')
            ->where('a.semester_id', $semester->id)
            ->where(fn ($q) => $q->where('a.import_batch_id', $batch->id)->orWhere('b.import_batch_id', $batch->id))
            ->where(fn ($q) => $q->whereColumn('a.week_pattern', 'b.week_pattern')
                ->orWhere('a.week_pattern', 'all')->orWhere('b.week_pattern', 'all'))
            ->select('rooms.number', 'rooms.building', 'a.day', 'a.start_time', 'a.course_code as c1', 'a.section as s1', 'b.course_code as c2', 'b.section as s2')
            ->limit(60)->get();

        foreach ($rows as $x) {
            $this->warnings[] = sprintf(
                'Room clash: %s (%s) on %s at %s — %s [%s] and %s [%s].',
                $x->number, $x->building, Days::name($x->day), Time::pretty($x->start_time),
                $x->c1, $x->s1, $x->c2, $x->s2
            );
        }
    }
}
