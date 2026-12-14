<?php

namespace App\Support;

/** Fixed choices offered on HR forms (contracts and employee placement). */
final class HrOptions
{
    public const CONTRACT_TYPES = ['Employment', 'Consultant', 'Agreement'];

    public const CURRENCIES = ['UGX', 'USD'];

    public const WORK_LOCATIONS = ['WITU-Kampala', 'WITU-Gulu', 'WITU-Cadence', 'WITU/Hive Colab', 'Hybrid'];

    /** Value sent by the work-location dropdown when "Other (specify)" is chosen. */
    public const OTHER = '__other';
}
