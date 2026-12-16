<?php

namespace App\Services\Meal;

use App\Models\SuccessStory;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\MealAccess;
use Illuminate\Validation\Rule;
use Throwable;

/** Submitting and reviewing success stories (shared by the website and the app). */
class SuccessStoryService
{
    public function __construct(private NotificationDispatcher $notify) {}

    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'participant_name' => ['nullable', 'string', 'max:150'],
            'programme_id' => ['nullable', 'integer', 'exists:programmes,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'cohort_id' => ['nullable', 'integer', 'exists:cohorts,id'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'before_situation' => ['nullable', 'string', 'max:5000'],
            'support_received' => ['nullable', 'string', 'max:5000'],
            'change_achieved' => ['required', 'string', 'max:5000'],
            'quote' => ['nullable', 'string', 'max:1000'],
            'story_date' => ['nullable', 'date', 'before_or_equal:today'],
            'location' => ['nullable', 'string', 'max:150'],
            'consent_obtained' => ['nullable', 'boolean'],
            'consent_date' => ['nullable', 'date', 'before_or_equal:today'],
            'consent_scope' => ['nullable', Rule::in(array_keys(SuccessStory::CONSENT_SCOPES))],
            'anonymise' => ['nullable', 'boolean'],
        ];
    }

    public static function clean(array $data): array
    {
        $data['consent_obtained'] = (bool) ($data['consent_obtained'] ?? false);
        $data['anonymise'] = (bool) ($data['anonymise'] ?? false);
        $data['consent_scope'] = $data['consent_scope'] ?? 'internal';
        if (! $data['consent_obtained']) {
            $data['consent_date'] = null;
        }

        return $data;
    }

    public function submit(array $data, User $by): SuccessStory
    {
        $story = SuccessStory::create(self::clean($data) + ['status' => 'submitted', 'submitted_by' => $by->id, 'story_date' => $data['story_date'] ?? now()->toDateString()]);

        try {
            $managers = MealAccess::recipients(true)->reject(fn ($u) => $u->id === $by->id);
            if ($managers->isNotEmpty()) {
                $this->notify->notifyMany($managers, 'success_story', 'New success story to review',
                    $by->name.' submitted "'.$story->title.'".', route('admin.meal.stories.index', ['status' => 'submitted']), ['for_role' => 'MEAL']);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $story;
    }

    /** @return string|null an error message, or null when done */
    public function review(SuccessStory $story, string $decision, ?string $note, User $by): ?string
    {
        if ($decision === 'approved' && ! $story->consent_obtained) {
            return 'Record the participant\'s consent before approving this story.';
        }

        $story->update(['status' => $decision, 'review_note' => $note, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);

        if ($story->submitter && $story->submitted_by !== $by->id) {
            try {
                $this->notify->notify($story->submitter, 'success_story', 'Success story '.$decision,
                    '"'.$story->title.'" was '.$decision.($note ? ': '.$note : '.'), route('admin.meal.stories.index'));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return null;
    }
}
