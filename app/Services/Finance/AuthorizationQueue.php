<?php

namespace App\Services\Finance;

use App\Models\ConceptNote;
use App\Models\PurchaseRequest;
use App\Models\StaffRefund;
use App\Models\User;
use App\Support\FinanceRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** What is waiting, for whom, across refunds, purchase requests and concept notes. */
class AuthorizationQueue
{
    public const KIND_LABELS = ['refund' => 'Staff refund', 'procurement' => 'Purchase request', 'concept_note' => 'Concept note'];

    private const WAITING = [
        'refund' => ['review' => ['submitted'], 'approve' => ['finance_reviewed'], 'authorize' => ['finance_approved']],
        'procurement' => ['review' => PurchaseRequest::DEPARTMENT_STATUSES, 'approve' => ['finance_reviewed'], 'authorize' => ['finance_approved']],
        'concept_note' => ['review' => ['reviewed'], 'approve' => ['finance_reviewed'], 'authorize' => ['finance_approved']],
    ];

    /** @return Collection<int, Model> newest 200 of each kind */
    public function rows(User $user, string $show, ?string $kind, string $search = ''): Collection
    {
        $rows = collect();
        foreach (array_keys(self::KIND_LABELS) as $name) {
            if ($kind && $kind !== $name) {
                continue;
            }
            $query = $this->query($name);
            match ($show) {
                'mine' => $this->waitingFor($query, $name, $user),
                'authorized' => $query->whereNotNull('authorized_at'),
                default => $query->whereIn('status', array_merge(...array_values(self::WAITING[$name]))),
            };
            $rows = $rows->concat($query->latest('updated_at')->limit(200)->get());
        }
        if ($search !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower($r->reference().' '.$r->headline().' '.self::requesterName($r)), mb_strtolower($search)));
        }

        return $rows->sortByDesc('updated_at')->values();
    }

    /** @return array{mine:int, progress:int} */
    public function counts(User $user): array
    {
        $mine = $progress = 0;
        foreach (array_keys(self::KIND_LABELS) as $name) {
            $mine += $this->waitingFor($this->query($name), $name, $user)->count();
            $progress += $this->query($name)->whereIn('status', array_merge(...array_values(self::WAITING[$name])))->count();
        }

        return compact('mine', 'progress');
    }

    /** Refunds the Executive Director authorized that are not fully paid. */
    public function toPay(): int
    {
        return StaffRefund::where('status', 'authorized')->count();
    }

    public static function requesterName(Model $record): string
    {
        return (string) ($record instanceof StaffRefund ? $record->staff_name : ($record instanceof ConceptNote ? $record->author?->name : $record->requester?->name));
    }

    /** The same rules as AuthorizationService::refusal(). */
    private function waitingFor(Builder $query, string $kind, User $user): Builder
    {
        $stages = array_filter(array_keys(FinanceRoles::STAGE_LABELS), fn ($stage) => FinanceRoles::does($stage, $user));
        $requester = ['refund' => 'user_id', 'procurement' => 'requester_user_id', 'concept_note' => 'author_user_id'][$kind];

        return $query->where(fn ($q) => $q->whereNull($requester)->orWhere($requester, '!=', $user->id))
            ->where(function ($q) use ($stages, $kind, $user) {
                $q->whereRaw('1 = 0');
                foreach ($stages as $stage) {
                    $q->orWhere(function ($s) use ($stage, $kind, $user) {
                        $s->whereIn('status', self::WAITING[$kind][$stage]);
                        if ($stage !== 'review') {
                            $s->where(fn ($x) => $x->whereNull('finance_reviewed_by')->orWhere('finance_reviewed_by', '!=', $user->id));
                        }
                        if ($stage === 'authorize') {
                            $s->where(fn ($x) => $x->whereNull('finance_approved_by')->orWhere('finance_approved_by', '!=', $user->id));
                        }
                    });
                }
            });
    }

    private function query(string $kind): Builder
    {
        return match ($kind) {
            'refund' => StaffRefund::query(),
            'procurement' => PurchaseRequest::with('requester:id,name', 'items')->where('authorization_required', true),
            'concept_note' => ConceptNote::with('author:id,name')->where('authorization_required', true),
        };
    }
}
