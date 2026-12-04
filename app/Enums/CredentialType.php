<?php

namespace App\Enums;

enum CredentialType: string
{
    case HttpBasic = 'http-basic';
    case Bearer = 'bearer';
    case GithubOauth = 'github-oauth';
    case GitlabToken = 'gitlab-token';

    /**
     * Get the name shown in the admin interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::HttpBasic => 'HTTP basic',
            self::Bearer => 'Bearer token',
            self::GithubOauth => 'GitHub OAuth token',
            self::GitlabToken => 'GitLab token',
        };
    }

    /**
     * Get the one-line hint shown under the name in the type choice.
     */
    public function hint(): string
    {
        return match ($this) {
            self::HttpBasic => __('A username and a password or key, for example repo.magento.com.'),
            self::Bearer => __('A single token sent in the Authorization header.'),
            self::GithubOauth => __('A personal access token for github.com.'),
            self::GitlabToken => __('A personal or deploy token for a GitLab host.'),
        };
    }

    /**
     * Determine whether this type is stored with a username.
     */
    public function requiresUsername(): bool
    {
        return $this === self::HttpBasic;
    }
}
