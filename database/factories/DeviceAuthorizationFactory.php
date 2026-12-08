<?php

namespace Database\Factories;

use App\Enums\DeviceAuthorizationStatus;
use App\Models\DeviceAuthorization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DeviceAuthorization>
 */
class DeviceAuthorizationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'device_code_hash' => DeviceAuthorization::hashDeviceCode(Str::random(40)),
            'user_code' => strtoupper(Str::random(8)),
            'project_slug' => 'webshop',
            'client_name' => 'laptop',
            'requested_ip' => '203.0.113.10',
            'status' => DeviceAuthorizationStatus::Pending,
            'expires_at' => now()->addMinutes(10),
        ];
    }

    /**
     * Give the authorization a known device code, for tests that poll with it.
     */
    public function withDeviceCode(string $deviceCode): static
    {
        return $this->state(fn (): array => ['device_code_hash' => DeviceAuthorization::hashDeviceCode($deviceCode)]);
    }

    public function approvedBy(User $user, Project $project): static
    {
        return $this->state(fn (): array => [
            'status' => DeviceAuthorizationStatus::Approved,
            'user_id' => $user->getKey(),
            'project_id' => $project->getKey(),
            'project_slug' => $project->slug,
            'approved_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }
}
