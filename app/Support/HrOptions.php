<?php

namespace App\Support;

/** Fixed choices offered on HR forms (contracts and employee placement). */
final class HrOptions
{
    public const CONTRACT_TYPES = ['Employment', 'Consultant', 'Agreement'];

    public const CURRENCIES = ['UGX', 'USD'];

    /** Employment types for employee records (same wording as recruitment vacancies). */
    public const EMPLOYMENT_TYPES = ['Full-time', 'Part-time', 'Contract', 'Consultancy', 'Internship', 'Volunteer', 'Temporary'];

    public const WORK_LOCATIONS = ['WITU-Kampala', 'WITU-Gulu', 'WITU-Cadence', 'WITU/Hive Colab', 'Hybrid'];

    /** Value sent by the work-location dropdown when "Other (specify)" is chosen. */
    public const OTHER = '__other';
}
