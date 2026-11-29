<?php

namespace App\Vault\Navigation;

use App\Models\User;

/**
 * The sections of the admin settings, for the section menu of the settings pages and for the single Settings item of
 * the sidebar. An admin only gets the sections their role allows.
 */
class SettingsSections
{
    /**
     * @var array<string, array{label: string, ability: string}>
     */
    private const SECTIONS = [
        'settings.organisation' => ['label' => 'Organisation', 'ability' => 'settings.organisation'],
        'settings.sso' => ['label' => 'Single sign-on', 'ability' => 'settings.sso'],
        'settings.access' => ['label' => 'Security', 'ability' => 'settings.security'],
        'settings.api' => ['label' => 'API', 'ability' => 'settings.api'],
        'settings.policies' => ['label' => 'Policies', 'ability' => 'settings.policies'],
        'settings.retention' => ['label' => 'Retention', 'ability' => 'settings.retention'],
        'settings.notifications' => ['label' => 'Notifications', 'ability' => 'settings.notifications'],
        'settings.approvals' => ['label' => 'Approvals', 'ability' => 'approval.manage'],
        'settings.history' => ['label' => 'History', 'ability' => 'settings.any'],
    ];

    /**
     * The sections the admin may open, in menu order, keyed by route name.
     *
     * @return array<string, string>
     */
    public function forUser(User $user): array
    {
        $sections = [];

        foreach (self::SECTIONS as $route => $section) {
            if ($user->can($section['ability'])) {
                $sections[$route] = __($section['label']);
            }
        }

        return $sections;
    }

    /**
     * The route name of the first section the admin may open, or null when there is none.
     */
    public function firstRoute(User $user): ?string
    {
        return array_key_first($this->forUser($user));
    }
}
