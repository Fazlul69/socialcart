<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PlanGate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class StaffController extends Controller
{
    private const ASSIGNABLE = [Role::Moderator, Role::Packer, Role::Owner];

    public function index(Request $request)
    {
        return Inertia::render('Settings/Staff', [
            'staff' => $request->user()->tenant->users()->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'role' => $u->role->value, 'role_label' => $u->role->label()]),
            'roles' => collect(self::ASSIGNABLE)->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()]),
        ]);
    }

    public function store(Request $request, PlanGate $gate)
    {
        $tenant = $request->user()->tenant;
        abort_unless($gate->allows($tenant, PlanGate::SEATS), 402, 'Your plan\'s staff seat limit is reached.');

        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, self::ASSIGNABLE))],
            'password' => ['required', Password::min(8)],
        ]);

        $tenant->users()->create($data);

        return back()->with('success', "{$data['name']} can now sign in with {$data['email']}.");
    }

    public function destroy(Request $request, User $user)
    {
        abort_unless($user->tenant_id === $request->user()->tenant_id, 404);
        abort_if($user->is($request->user()), 422, 'You cannot remove yourself.');
        $user->delete();

        return back()->with('success', "{$user->name} removed.");
    }
}
