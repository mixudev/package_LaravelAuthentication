<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Models;

use Illuminate\Database\Eloquent\Model;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;

/**
 * Explicit binding between a local user and an external OAuth/social provider identity.
 *
 * @property int $id
 * @property int|string $user_id
 * @property string $provider
 * @property string $provider_user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class SocialIdentity extends Model
{
    protected $fillable = [
        'user_id',
        'provider',
        'provider_user_id',
    ];

    public function getTable(): string
    {
        return AuthenticationConfig::tableName('social_identities', 'authentication_social_identities');
    }
}
