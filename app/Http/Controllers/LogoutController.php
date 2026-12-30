<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Sign out. Teachers use shared school computers, so the next person must not
 * be able to open the attendance pages. Kept out of AuthController on purpose.
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request)
    {
        $teacherId = $request->session()->get('teacher_id');

        if ($teacherId !== null) {
            // Drop the emailed link too, so it cannot be used again from this
            // browser's history. The teacher just asks for a new one.
            User::whereKey($teacherId)->update([
                'login_token' => null,
                'login_token_expires_at' => null,
            ]);
        }

        $request->session()->forget(['teacher_logged_in', 'teacher_id', 'teacher_name', 'login_token_expires_at']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login.form')->with('message', 'Signed out.');
    }
}
