<?php

namespace App\Http;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthController
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Use a password of up to 72 bytes.']);
        }
        $data['email'] = Str::lower($data['email']);
        $user = User::create($data);
        Auth::login($user);
        $request->session()->regenerate();
        return response()->json(['next' => '/store'], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials = ['email' => Str::lower($data['email']), 'password' => $data['password'], 'disabled_at' => null];
        $adminLogin = $request->routeIs('admin.authenticate');
        if ($adminLogin) {
            $credentials['is_admin'] = true;
        }
        $valid = Auth::attemptWhen($credentials, function () use ($request) {
            $request->session()->invalidate();
            return true;
        });
        if (!$valid) {
            throw ValidationException::withMessages(['email' => 'The email or password did not match.']);
        }
        $request->session()->regenerate();
        $request->session()->put('access_version',(int)$request->user()->access_version);
        return response()->json(['next' => $request->user()->is_admin ? '/admin' : '/dashboard']);
    }

    public function logout(Request $request)
    {
        $admin = (bool)$request->user()?->is_admin;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['next' => $admin ? '/admin/login' : '/login']);
    }
}
