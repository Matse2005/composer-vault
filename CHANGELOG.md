# Changelog

All notable changes to Composer Vault are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- A "Connect Composer" panel on the token page with the commands to install the Composer plugin (a separate package, `matsevh/composer-vault-plugin`, configurable with `VAULT_PLUGIN_PACKAGE`) and to store the token of the project with `composer vault:login`. The plugin loads the credentials from the vault on every Composer command, so releases need no `auth.json` and the deploy script needs no extra lines. The "Use in composer.json" modal on the project page shows the same commands and no longer the `COMPOSER_AUTH` line.
- Local tokens for developers. A developer with the new `tokens.local` permission makes their own token on the Local tokens page, for a project they may open and that has local access switched on. A local token only returns the credentials marked "Available on developer machines", works for at most `VAULT_LOCAL_TOKEN_MAX_DAYS` days (default 30), and is refused from the production addresses of the project, with its own result in the access log. Local access needs at least one production address. It also stops when the owner is deactivated or loses the project or the permission. The Admin role gets the permission, other roles can be given it on the Roles page.

## [1.0.0]

First release.

### Added

- Encrypted storage of Composer credentials (http-basic, bearer and others) with envelope encryption: every credential has its own data key, and the data keys are encrypted with a master key (`VAULT_KEY`) that is kept outside the database. Key rotation with `vault:rotate-key` and previous keys in `VAULT_PREVIOUS_KEYS`.
- Projects, credentials and access tokens, managed in an admin interface. Tokens are shown once, stored only as a hash, and can be limited to IP addresses, given an expiry and revoked.
- The API endpoint `GET /api/v1/projects/{slug}/composer-auth`, which returns the credentials of a project as `COMPOSER_AUTH` JSON, with rate limiting, blocking of repeated failed attempts and an access log.
- A hash-chained audit log of every admin change, with chain verification in the admin interface and in `vault:doctor`.
- Admin accounts by invitation, a mandatory second factor (authenticator app or passkey), deactivation of admins, session hardening, an optional admin IP allowlist and a strict content security policy.
- `vault:install` to prepare the keys and the database and create the first admin, and `vault:doctor` with a Security status page and failure notifications by mail or Slack.
- Installation guides for Laravel Forge and VitoDeploy.

### Also in this release

- Every credential and every server token belongs to exactly one project. A credential can be moved to another project, and a host can be used once per project. Credentials and tokens are reached through their project page, which also shows the project's recent fetches and changes and a ready-to-paste `composer.json` snippet.
- The admin interface follows the Composer Vault design system: design tokens for light and dark, self-hosted Instrument Sans and JetBrains Mono fonts, shared components, recent projects and a search in the sidebar.
- Roles: Owner, Admin and Auditor, extended with custom roles and 22 permissions, with optional approval of critical changes by a second Owner.
- Single sign-on through an OpenID Connect identity provider, role mapping from a groups claim, enforcement with break-glass Owners and sign-out at the provider.
- A settings store with a dashboard and a `vault:settings` command. A value set in the environment overrides the dashboard value and locks the field.
- Admin lifecycle, retention with audit log checkpoints, personal data export and pseudonymisation, a security event stream, security alerts, incident tools, access reviews with a token lifetime policy, and a compliance report.
- Documents for single sign-on, personal data and security controls in `docs/compliance/`.

### Dependencies

- Added `laravel/socialite`, `jeffersongoncalves/laravel-oidc` and `firebase/php-jwt`.
[Unreleased]: https://github.com/Matse2005/composer-vault/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/Matse2005/composer-vault/releases/tag/v1.0.0
