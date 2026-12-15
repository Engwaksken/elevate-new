<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\FundingSource;
use App\Models\Programme;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Project / programme codes and donor codes offered on requisition forms.
 * Project codes come from programmes and projects, donor codes from the
 * Funding Sources list. "Other code..." keeps free typing for anything else.
 */
class FinanceCodes
{
    public const OTHER = '__other';

    /** @return array{programmes: Collection, projects: Collection} code => label */
    public static function projectOptions(): array
    {
        $label = fn ($r) => $r->code.' - '.$r->name;

        return [
            'programmes' => Programme::whereNotNull('code')->where('code', '!=', '')->where('status', '!=', 'cancelled')->orderBy('code')->get(['code', 'name'])->mapWithKeys(fn ($r) => [$r->code => $label($r)]),
            'projects' => Project::whereNotNull('code')->where('code', '!=', '')->where('status', '!=', 'cancelled')->orderBy('code')->get(['code', 'name'])->mapWithKeys(fn ($r) => [$r->code => $label($r)]),
        ];
    }

    /** @return Collection code => label */
    public static function donorOptions(): Collection
    {
        return FundingSource::where('is_active', true)->whereNotNull('code')->where('code', '!=', '')->orderBy('name')->get(['code', 'name'])
            ->mapWithKeys(fn ($r) => [$r->code => $r->code.' - '.$r->name]);
    }

    /** Donor code for a funding source name stored on a budget line or activity (its code if it has one). */
    public static function donorCodeFor(?string $fundingSource): ?string
    {
        if (blank($fundingSource)) {
            return null;
        }

        return FundingSource::where('name', $fundingSource)->value('code') ?: $fundingSource;
    }

    /** Project code an activity falls back to: its project's, else its programme's. */
    public static function projectCodeFor(?Activity $activity): ?string
    {
        return $activity?->project?->code ?: $activity?->programme?->code;
    }

    /** Turn "Other code..." choices into the typed code before validation. */
    public static function resolveOther(Request $request): void
    {
        foreach (['project_code', 'donor_code'] as $field) {
            if ($request->input($field) === self::OTHER) {
                $request->merge([$field => trim((string) $request->input($field.'_other')) ?: null]);
            }
        }
    }
}
