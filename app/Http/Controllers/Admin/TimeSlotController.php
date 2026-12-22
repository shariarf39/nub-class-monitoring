<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TimeSlot;
use App\Support\Time;
use Illuminate\Http\Request;

class TimeSlotController extends Controller
{
    public function index()
    {
        return view('admin.time-slots', ['slots' => TimeSlot::ordered()]);
    }

    /** Save the full list of standard slots (rows with empty label are deleted). */
    public function save(Request $request)
    {
        $request->validate([
            'slots' => ['array'],
            'slots.*.label' => ['nullable', 'string', 'max:40'],
            'slots.*.start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'slots.*.end_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'slots.*.shift' => ['nullable', 'in:day,evening'],
        ]);

        $keep = [];
        $sort = 0;
        foreach ($request->input('slots', []) as $key => $row) {
            if (empty($row['label']) || empty($row['start_time']) || empty($row['end_time'])) {
                continue;
            }
            $attrs = [
                'label' => $row['label'],
                'start_time' => Time::normalize($row['start_time']),
                'end_time' => Time::normalize($row['end_time']),
                'shift' => $row['shift'] ?? 'day',
                'sort' => ++$sort,
            ];
            $slot = is_numeric($key) && ($existing = TimeSlot::find($key)) ? tap($existing)->update($attrs) : TimeSlot::create($attrs);
            $keep[] = $slot->id;
        }
        TimeSlot::whereNotIn('id', $keep)->get()->each->delete();

        return back()->with('success', 'Time slots saved.');
    }
}
