<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\SettingsService;
use Carbon\Carbon;

/**
 * Finance settings the organisation has to decide on:
 *  - when purchase requests and concept notes start to need the Executive Director (staff refunds always do);
 *  - which AI provider, if any, may read receipts.
 */
class AuthorizationPolicy
{
    private const SINCE = 'finance.authorization_since';

    private const AI_PROVIDER = 'finance.receipt_ai_provider';

    private const TOLERANCE = 'finance.receipt_tolerance';

    public function __construct(private SettingsService $settings) {}

    public function enabled(): bool
    {
        return filled($this->settings->get(self::SINCE));
    }

    public function since(): ?Carbon
    {
        $since = $this->settings->get(self::SINCE);

        return filled($since) ? Carbon::parse($since) : null;
    }

    /** One way: once requests depend on it, there is no button to skip the Executive Director again. */
    public function enable(): void
    {
        if (! $this->enabled()) {
            $this->settings->set(self::SINCE, now()->toIso8601String(), 'string', 'finance');
        }
    }

    /** Where receipts may be sent (AiIntegration::destination), or null when they are only checked by hand. */
    public function receiptDestination(): ?string
    {
        return $this->settings->get(self::AI_PROVIDER) ?: null;
    }

    public function approveReceiptDestination(?string $destination): void
    {
        $this->settings->set(self::AI_PROVIDER, (string) $destination, 'string', 'finance');
    }

    /** Allowed difference between a receipt and its expense lines, in minor units. Exact match unless changed. */
    public function toleranceMinor(): int
    {
        return max(0, (int) $this->settings->get(self::TOLERANCE, 0));
    }

    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isActive() && ($user->isSuperAdmin() || \App\Support\FinanceRoles::isExecutive($user));
    }
}
