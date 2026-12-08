<?php

namespace App\Models;

use App\Enums\CourierProvider;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CourierAccount extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['credentials', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'provider' => CourierProvider::class,
            // Laravel's encrypter uses AES-256-CBC with the app key (NFR: encrypted at rest).
            'credentials' => 'encrypted:array',
            'webhook_secret' => 'encrypted',
            'is_default' => 'boolean',
            'sandbox' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $account) {
            $account->uuid ??= (string) Str::uuid();
            $account->webhook_secret ??= Str::random(40);
        });
    }

    public function credential(string $key): ?string
    {
        return $this->credentials[$key] ?? null;
    }

    public function webhookUrl(): string
    {
        return route('webhooks.courier', ['provider' => $this->provider->value, 'account' => $this->uuid]);
    }
}
