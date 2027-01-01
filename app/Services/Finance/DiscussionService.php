<?php

namespace App\Services\Finance;

use App\Models\FinanceDiscussionComment;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\AuditService;
use App\Services\NotificationDispatcher;
use App\Support\FinanceRoles;
use Illuminate\Database\Eloquent\Model;

/** The confidential discussion between Finance and the Executive Director on one request. */
class DiscussionService
{
    public function __construct(private NotificationDispatcher $notifications, private AuditService $audit) {}

    public function post(Model $record, User $author, array $data, array $files): FinanceDiscussionComment
    {
        abort_unless($record->discussableBy($author), 403);

        // Only people who can read the discussion can be named in it.
        $readers = FinanceRoles::team([$author->id, $record->requesterId()]);
        $mentions = $readers->whereIn('id', array_map('intval', $data['mentions'] ?? []))->values();
        $parent = isset($data['parent_id']) ? $record->discussion()->find($data['parent_id']) : null;

        $comment = FinanceDiscussionComment::create([
            'subject_type' => $record->getMorphClass(), 'subject_id' => $record->getKey(), 'parent_id' => $parent?->id,
            'user_id' => $author->id, 'author_name' => $author->name, 'body' => $data['body'], 'needs_clarification' => (bool) ($data['needs_clarification'] ?? false),
            'mentions' => $mentions->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all() ?: null,
            'files' => $files ? PaymentVoucher::storeFiles($files, 'finance/discussions') : null,
        ]);

        $people = $mentions->isNotEmpty() ? $mentions : $readers;
        if ($parent?->user_id && ! $people->contains('id', $parent->user_id)) {
            $people = $people->merge($readers->where('id', $parent->user_id));
        }
        // The message itself never leaves the page.
        $this->notifications->notifyMany($people, 'finance_authorization', $record->reference().': '.($comment->needs_clarification ? 'clarification requested' : 'new message'), 'Open the request to read it.', $record->financeUrl().'#discussion', ['kind' => $record->authorizationKind(), 'id' => $record->getKey()]);
        $this->audit->log('finance_authorization', 'discussion_message', $record, [], ['reference' => $record->reference(), 'comment_id' => $comment->id, 'needs_clarification' => $comment->needs_clarification]);

        return $comment;
    }
}
