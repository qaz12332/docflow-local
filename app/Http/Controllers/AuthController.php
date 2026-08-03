<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * 登出（POST）。
     *
     * 用传统 Controller 而不是 Livewire：Livewire 内 Auth::logout() +
     * session()->invalidate() 会让当前组件 snapshot checksum 失效产生 419。
     * 埋点必须在 Auth::logout() 之前（此时 Auth::user() 还在）。
     */
    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if ($user) {
            ActivityLogger::log(ActivityLog::ACTION_LOGOUT, 'user', $user->id, $user->name);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
