<?php

namespace App\Support\Users;

use App\Models\User;
use App\Support\Health\ApplicationOrigin;
use Illuminate\Support\Collection;

class AdministratorAccessAudit
{
    /**
     * @return list<string>
     */
    public function legacyEmails(): array
    {
        return config('cms.legacy_super_admin_emails', []);
    }

    /**
     * @return Collection<int, User>
     */
    public function roleAdministrators(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_ADMINISTRATOR)
            ->orderBy('email')
            ->get();
    }

    /**
     * Active users who are administrators only because of CMS_LEGACY_SUPER_ADMIN_EMAILS.
     *
     * @return Collection<int, User>
     */
    public function legacyOnlyAdministrators(): Collection
    {
        return User::query()
            ->orderBy('email')
            ->get()
            ->filter(function (User $user): bool {
                return $user->isActiveAccount()
                    && $user->isAdministrator()
                    && $user->role !== User::ROLE_ADMINISTRATOR;
            });
    }

    /**
     * @return list<array{severity: string, message: string}>
     */
    public function configurationIssues(): array
    {
        $issues = [];
        $legacy = $this->legacyEmails();
        $environment = app()->environment();

        if ($environment === 'production' && $legacy !== []) {
            $issues[] = [
                'severity' => 'critical',
                'message' => 'CMS_LEGACY_SUPER_ADMIN_EMAILS is non-empty in production. Promote listed users to the administrator role, then clear this variable and refresh config.',
            ];
        }

        if ($environment === 'local') {
            $origin = ApplicationOrigin::fromConfig();

            if ($origin->valid && ! $origin->isLocalHost()) {
                $issues[] = [
                    'severity' => 'warning',
                    'message' => 'APP_ENV is local but APP_URL is not localhost. Do not use local on internet-facing hosts.',
                ];
            }
        }

        if ($environment === 'local' && $legacy === [] && ! $this->appEnvIsTesting()) {
            $issues[] = [
                'severity' => 'warning',
                'message' => 'No legacy administrator emails are configured. Set CMS_LEGACY_SUPER_ADMIN_EMAILS=admin@example.com locally if you rely on the seeded admin account.',
            ];
        }

        if ($this->legacyOnlyAdministrators()->isNotEmpty()) {
            $issues[] = [
                'severity' => 'warning',
                'message' => 'Some active users have administrator access via legacy email only. Run php artisan cms:promote-legacy-administrators before clearing CMS_LEGACY_SUPER_ADMIN_EMAILS.',
            ];
        }

        return $issues;
    }

    /**
     * @return array{
     *     app_environment: string,
     *     legacy_emails: list<string>,
     *     role_administrators: list<array{id: int|string|null, email: string, is_active: bool}>,
     *     legacy_only_administrators: list<array{id: int|string|null, email: string, role: string}>,
     *     configuration_issues: list<array{severity: string, message: string}>
     * }
     */
    public function report(): array
    {
        return [
            'app_environment' => app()->environment(),
            'legacy_emails' => $this->legacyEmails(),
            'role_administrators' => $this->roleAdministrators()
                ->map(fn (User $user): array => [
                    'id' => $user->getKey(),
                    'email' => $user->email,
                    'is_active' => $user->isActiveAccount(),
                ])
                ->values()
                ->all(),
            'legacy_only_administrators' => $this->legacyOnlyAdministrators()
                ->map(fn (User $user): array => [
                    'id' => $user->getKey(),
                    'email' => $user->email,
                    'role' => $user->role,
                ])
                ->values()
                ->all(),
            'configuration_issues' => $this->configurationIssues(),
        ];
    }

    public function hasBlockingConfigurationIssues(): bool
    {
        foreach ($this->configurationIssues() as $issue) {
            if ($issue['severity'] === 'critical') {
                return true;
            }
        }

        return false;
    }

    private function appEnvIsTesting(): bool
    {
        return app()->environment('testing');
    }
}