@extends($chatLayout)
@section('title', ($chatRoute === 'admin.chat' ? 'Staff Chat' : 'Participant Chat').' | ElevateHer360')
@section('content')
@include('participant.chat._styles')
<style>.chat-stats{margin-bottom:14px}.ehc.is-list{height:calc(100vh - 290px)}</style>
<div class="admin-stats-grid chat-stats">
    <x-stat-card label="Conversations" :value="$stats['direct'] + $stats['groups']" icon="fa-comments" :hint="$stats['direct'].' one to one, '.$stats['groups'].' '.($stats['groups'] === 1 ? 'group' : 'groups')" />
    <x-stat-card label="Waiting for your reply" :value="$stats['to_answer']" icon="fa-reply" :hint="$stats['to_answer'] ? 'The other person wrote last' : 'Nobody is waiting'" :tone="$stats['to_answer'] ? 'warning' : null" />
    <x-stat-card label="Messages received" :value="$stats['received']" icon="fa-envelope" hint="In the last 7 days" />
    <x-stat-card label="Files shared" :value="$stats['files']" icon="fa-paperclip" hint="In all your conversations" />
</div>
<div class="ehc is-list">
    @include('participant.chat._sidebar', ['activeId' => null])
    <section class="ehc-main" aria-label="Conversation">
        <div class="ehc-welcome">
            <div class="ehc-welcome-icon" aria-hidden="true"><i class="fas fa-comments"></i></div>
            <h2>Your messages</h2>
            <p>Pick a conversation on the left, or start a new one with one person or a group. You can share files in any chat. Only members of a conversation can read its messages.</p>
            <button type="button" class="btn btn-primary" data-modal-open="chat-create"><i class="fas fa-plus" aria-hidden="true"></i> New conversation</button>
        </div>
    </section>
</div>
@include('participant.chat._modals')
@endsection
