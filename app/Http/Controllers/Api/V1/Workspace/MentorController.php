<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Models\MentorMatch;
use App\Models\MentorshipSession;
use App\Models\ParticipantGoal;
use Illuminate\Http\Request;

/** Mentors in the app: their mentees, sessions and the mentees' goals. */
class MentorController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $matches = MentorMatch::with('mentee:id,name,email,phone')->where('mentor_user_id', $userId)
            ->whereIn('status', ['active', 'pending'])->orderBy('status')->get();
        $sessions = MentorshipSession::with('match.mentee:id,name')->whereIn('mentor_match_id', $matches->pluck('id'))
            ->orderByDesc('scheduled_at')->limit(100)->get();
        $goals = ParticipantGoal::whereIn('user_id', $matches->pluck('mentee_user_id'))->get()->groupBy('user_id');

        return response()->json([
            'mentees' => $matches->map(fn (MentorMatch $m) => [
                'match_id' => $m->id,
                'status' => $m->status,
                'name' => $m->mentee?->name,
                'email' => $m->mentee?->email,
                'phone' => $m->mentee?->phone,
                'start_date' => $m->start_date?->toDateString(),
                'end_date' => $m->end_date?->toDateString(),
                'sessions' => $sessions->where('mentor_match_id', $m->id)->count(),
                'goals' => ($goals[$m->mentee_user_id] ?? collect())->map(fn ($g) => [
                    'title' => $g->title,
                    'status' => $g->status,
                    'progress_percent' => (float) $g->progress_percent,
                    'target_date' => $g->target_date ? \Illuminate\Support\Carbon::parse($g->target_date)->toDateString() : null,
                ])->values(),
            ])->values(),
            'sessions' => $sessions->map(fn (MentorshipSession $s) => $this->session($s))->values(),
        ]);
    }

    public function storeSession(Request $request, MentorMatch $match)
    {
        abort_unless((int) $match->mentor_user_id === (int) $request->user()->id, 403, 'This is not one of your mentees.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'agenda' => ['nullable', 'string'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480'],
            'meeting_link' => ['nullable', 'url'],
            'venue' => ['nullable', 'string', 'max:190'],
        ]);

        $session = $match->sessions()->create($data);

        return response()->json(['message' => 'Mentorship session scheduled.', 'session' => $this->session($session->load('match.mentee:id,name'))], 201);
    }

    public function completeSession(Request $request, MentorshipSession $session)
    {
        $session->load('match');
        abort_unless((int) $session->match?->mentor_user_id === (int) $request->user()->id, 403, 'This is not one of your sessions.');

        $data = $request->validate([
            'mentor_attended' => ['nullable', 'boolean'],
            'mentee_attended' => ['nullable', 'boolean'],
            'session_notes' => ['nullable', 'string'],
            'agreed_actions' => ['nullable', 'string'],
            'next_session_at' => ['nullable', 'date', 'after:now'],
        ]);

        $session->update($data + ['status' => 'completed']);

        return response()->json(['message' => 'Mentorship session completed.', 'session' => $this->session($session->fresh('match.mentee:id,name'))]);
    }

    private function session(MentorshipSession $s): array
    {
        return [
            'id' => $s->id,
            'match_id' => $s->mentor_match_id,
            'mentee' => $s->match?->mentee?->name,
            'title' => $s->title,
            'agenda' => $s->agenda,
            'scheduled_at' => $s->scheduled_at?->toIso8601String(),
            'duration_minutes' => $s->duration_minutes,
            'meeting_link' => $s->meeting_link,
            'venue' => $s->venue,
            'status' => $s->status ?: 'scheduled',
            'session_notes' => $s->session_notes,
            'agreed_actions' => $s->agreed_actions,
        ];
    }
}
