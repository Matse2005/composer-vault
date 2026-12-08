<?php

namespace App\Models;

use App\Enums\DeviceAuthorizationStatus;
use Database\Factories\DeviceAuthorizationFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A login that a machine started with the Composer plugin and that a developer approves in the browser. Only the hash
 * of the device code is stored. The session itself is made when the machine collects it, so no plain token is stored.
 *
 * @property string $id
 * @property string $device_code_hash
 * @property string $user_code
 * @property string $project_slug
 * @property string $client_name
 * @property string $requested_ip
 * @property DeviceAuthorizationStatus $status
 * @property int|null $user_id
 * @property string|null $project_id
 * @property Carbon|null $approved_at
 * @property Carbon|null $last_polled_at
 * @property Carbon $expires_at
 * @property-read User|null $user
 * @property-read Project|null $project
 */
#[Hidden(['device_code_hash'])]
class DeviceAuthorization extends Model
{
    /** @use HasFactory<DeviceAuthorizationFactory> */
    use HasFactory, HasUlids;

    /**
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeviceAuthorizationStatus::class,
            'approved_at' => 'datetime',
            'last_polled_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Turn what a person types into the stored form: upper case, without the dash or spaces.
     */
    public static function normalizeUserCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function hashDeviceCode(string $deviceCode): string
    {
        return hash('sha256', $deviceCode);
    }
}
