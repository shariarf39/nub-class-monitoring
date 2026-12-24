<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Activity;
use App\Support\Hours;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Super Admin: how capacity is counted. */
class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'eveningUntil' => Hours::eveningUntil(),
            'options' => Hours::EVENING_UNTIL,
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'evening_count_until' => ['required', Rule::in(array_keys(Hours::EVENING_UNTIL))],
        ]);
        $old = Hours::eveningUntil();
        Setting::put('evening_count_until', $data['evening_count_until']);
        if ($old !== $data['evening_count_until']) {
            Activity::log('updated', 'Changed counting hours: evening programmes counted until '
                .\App\Support\Time::pretty($data['evening_count_until']).' (was '.\App\Support\Time::pretty($old).')',
                null, ['evening_count_until' => [$old, $data['evening_count_until']]]);
        }
        return back()->with('success', 'Saved. Evening hours are now counted until '.\App\Support\Time::pretty($data['evening_count_until']).'.');
    }
}
