<?php

namespace App\Http\Controllers\Settings;

use App\Enums\CourierProvider;
use App\Http\Controllers\Controller;
use App\Models\CourierAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CourierAccountController extends Controller
{
    public function index()
    {
        return Inertia::render('Settings/Couriers', [
            'accounts' => CourierAccount::orderByDesc('is_default')->get()->map(fn (CourierAccount $a) => [
                'id' => $a->id,
                'provider' => $a->provider->value,
                'provider_label' => $a->provider->label(),
                'label' => $a->label,
                'is_default' => $a->is_default,
                'sandbox' => $a->sandbox,
                'webhook_url' => $a->webhookUrl(),
                // Shown so the seller can paste it into the courier panel; keys stay hidden.
                'webhook_secret' => $a->webhook_secret,
                'masked' => collect($a->credentials)->map(fn ($v, $k) => in_array($k, ['store_id', 'username'], true) ? $v : '••••'.substr((string) $v, -4)),
            ]),
            'providers' => collect(CourierProvider::cases())->map(fn ($p) => ['value' => $p->value, 'label' => $p->label(), 'fields' => $p->credentialFields()]),
        ]);
    }

    public function store(Request $request)
    {
        $provider = CourierProvider::tryFrom((string) $request->input('provider'));
        $rules = ['provider' => ['required', Rule::enum(CourierProvider::class)], 'label' => 'nullable|string|max:40', 'sandbox' => 'boolean'];
        foreach ($provider?->credentialFields() ?? [] as $field) {
            $rules["credentials.{$field}"] = 'required|string|max:255';
        }
        $data = $request->validate($rules);

        DB::transaction(function () use ($data, $provider) {
            $first = ! CourierAccount::exists();
            CourierAccount::create([
                'provider' => $provider,
                'label' => $data['label'] ?? null,
                'credentials' => collect($data['credentials'])->only($provider->credentialFields())->all(),
                'sandbox' => $data['sandbox'] ?? false,
                'is_default' => $first,
            ]);
        });

        return back()->with('success', "{$provider->label()} connected. Paste the webhook URL and secret into your {$provider->label()} panel to get live status updates.");
    }

    public function makeDefault(CourierAccount $account)
    {
        DB::transaction(function () use ($account) {
            CourierAccount::query()->update(['is_default' => false]);
            $account->update(['is_default' => true]);
        });

        return back()->with('success', 'Default courier updated.');
    }

    public function destroy(CourierAccount $account)
    {
        $account->delete();

        return back()->with('success', 'Courier account removed.');
    }
}
