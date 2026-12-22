<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Support\Activity;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            $request->session()->regenerate();
            Activity::log('login', 'Signed in', Auth::user());
            return redirect()->intended(route('dashboard'));
        }

        // the typed address is kept so repeated attempts on one account show up; the password never is
        $known = \App\Models\User::where('email', $credentials['email'])->first();
        Activity::log('login_failed', 'Failed sign-in for '.$credentials['email'].($known && ! $known->is_active ? ' (account disabled)' : ($known ? ' (wrong password)' : ' (no such account)')), $known, null, null);

        return back()->withErrors(['email' => 'Invalid email or password, or the account is disabled.'])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Activity::log('logout', 'Signed out', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
