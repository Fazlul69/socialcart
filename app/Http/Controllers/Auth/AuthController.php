<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required']);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'These details do not match our records.']);
        }
        $request->session()->regenerate();

        return redirect()->intended('/dashboard');
    }

    public function showRegister()
    {
        return Inertia::render('Auth/Register');
    }

    /** Sign-up creates the shop (tenant) on the free_unlimited plan and its owner. */
    public function register(Request $request)
    {
        $data = $request->validate([
            'shop_name' => 'required|string|max:80',
            'name' => 'required|string|max:80',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'plan_id' => Plan::default()->id,
                'name' => $data['shop_name'],
                'slug' => Tenant::uniqueSlug($data['shop_name']),
                'phone' => $data['phone'] ?? null,
            ]);

            return User::create([
                'tenant_id' => $tenant->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => Role::Owner,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/dashboard')->with('success', 'Your shop is ready. Add a product to get started.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
