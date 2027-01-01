<?php

namespace Tests\Feature;

use App\Models\ConceptNote;
use App\Models\ParticipantConversation;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Purchase requests and concept notes open in tabbed dialogs over their lists; staff pages have statistics cards. */
class RequestDialogsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->me = $this->staff();
    }

    private function staff(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    /** Alone for the list page's script, and over the list for everyone else. */
    private function assertDialog(string $url, string $text, ?string $list): void
    {
        $alone = $this->get($url.'?modal=1', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee($text)->getContent();
        $this->assertStringNotContainsString('<html', $alone);
        $this->assertSame(1, substr_count($alone, 'data-record-modal '));
        $page = $this->get($url)->assertOk()->assertSee($text)->assertSee('id="recordModal"', false)->assertSee('<html', false);
        if ($list) {
            $page->assertSee('data-list-url="'.$list.'"', false);
        }
    }

    private function request(array $with = []): PurchaseRequest
    {
        $pr = PurchaseRequest::create($with + ['request_number' => 'PR-77', 'requester_user_id' => $this->me->id, 'justification' => 'Paper for the class', 'currency' => 'UGX', 'estimated_total' => 500, 'status' => 'draft']);
        $pr->items()->create(['item_name' => 'Ruled paper', 'quantity' => 2, 'estimated_unit_cost' => 250, 'estimated_total' => 500]);

        return $pr;
    }

    private function note(array $with = []): ConceptNote
    {
        return ConceptNote::create($with + ['reference_number' => 'CN-77', 'title' => 'Learning visit', 'author_user_id' => $this->me->id, 'status' => 'draft', 'total_amount' => 5000, 'sections' => ['background' => 'Why we go']]);
    }

    public function test_purchase_requests_open_over_the_list(): void
    {
        $pr = $this->request();
        $list = route('staff.purchase-requests.index');
        $this->actingAs($this->me);
        $this->assertDialog(route('staff.purchase-requests.show', $pr), 'Ruled paper', $list);
        $this->assertDialog(route('staff.purchase-requests.edit', $pr), 'Ruled paper', $list);

        // A mistake in the edit dialog opens that dialog again at the right tab, and not the one for a new request.
        $edit = route('staff.purchase-requests.edit', $pr);
        $bad = ['justification' => 'Typed again', 'items' => [['item_name' => 'Ruled paper', 'quantity' => 0]]];
        $html = $this->followingRedirects()->from($edit)->put(route('staff.purchase-requests.update', $pr), $bad)->assertOk()->assertSee('Typed again')->getContent();
        $this->assertSame(1, substr_count($html, 'data-error-tab="items"'));
        $this->assertStringNotContainsString(' data-modal-autoopen', $html);
        $this->assertStringNotContainsString('items.0.quantity', $html);
        // A mistake in a new one opens the new form.
        $html = $this->followingRedirects()->from($list)->post(route('staff.purchase-requests.store'), $bad)->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, ' data-modal-autoopen'));

        $this->actingAs($this->staff())->get(route('staff.purchase-requests.show', $pr))->assertForbidden();
    }

    public function test_concept_notes_open_over_the_list(): void
    {
        $note = $this->note();
        $list = route('staff.concept-notes.index');
        $this->actingAs($this->me);
        $this->assertDialog(route('staff.concept-notes.create'), 'New concept note', $list);
        $this->assertDialog(route('staff.concept-notes.show', $note), 'Why we go', $list);
        $this->assertDialog(route('staff.concept-notes.edit', $note), 'Why we go', $list);

        $html = $this->followingRedirects()->from(route('staff.concept-notes.edit', $note))->put(route('staff.concept-notes.update', $note), ['title' => 'Kept title', 'currency' => 'UGX', 'budget' => [['item' => 'Van', 'rate' => 'x']]])
            ->assertOk()->assertSee('Kept title')->assertSee('budget rate')->getContent();
        $this->assertSame(1, substr_count($html, 'data-error-tab="budget"'));

        $this->actingAs($this->staff())->get(route('staff.concept-notes.show', $note))->assertForbidden();
    }

    public function test_reviewers_open_them_over_their_own_list(): void
    {
        $note = $this->note(['status' => 'submitted']);
        $this->actingAs($this->staff('finance'));
        $this->assertDialog(route('admin.finance.concept-notes.show', $note), 'Why we go', route('admin.finance.concept-notes.index'));

        $pr = $this->request(['status' => 'submitted']);
        $this->assertDialog(route('admin.authorizations.purchase', $pr), 'Ruled paper', route('admin.authorizations.index'));

        // Procurement officers may see these records but not the Finance lists.
        $note->update(['status' => 'approved']);
        $officer = $this->staff('procurement-officer');
        $this->actingAs($officer);
        $this->assertDialog(route('admin.finance.concept-notes.show', $note), 'Why we go', route('admin.procurement.dashboard'));
        $this->assertDialog(route('admin.authorizations.purchase', $pr), 'Ruled paper', route('admin.procurement.requests.index'));
    }

    public function test_statistics_cards_count_only_my_own_records(): void
    {
        $this->note(['status' => 'approved']);
        $this->note(['reference_number' => 'CN-78', 'status' => 'returned']);
        $other = $this->staff();
        $this->note(['reference_number' => 'CN-79', 'author_user_id' => $other->id, 'status' => 'approved', 'total_amount' => 87654]);
        $this->actingAs($this->me)->get(route('staff.concept-notes.index'))->assertOk()
            ->assertSeeInOrder(['Written by you', '1 returned for changes', 'Nothing waiting', 'UGX 5,000'])->assertDontSee('92,654')->assertDontSee('87,654');

        $chat = function (array $people, string $type, User $writer) {
            $c = ParticipantConversation::create(['type' => $type, 'title' => $type === 'group' ? 'Team' : null, 'created_by' => $people[0]->id]);
            $c->members()->attach(collect($people)->pluck('id'), ['joined_at' => now()]);
            $c->messages()->create(['sender_id' => $writer->id, 'body' => 'Hello']);
        };
        $chat([$this->me, $other], 'direct', $other);
        $chat([$this->me, $other], 'group', $other);
        $chat([$other, $this->staff()], 'direct', $other);
        $stats = $this->get(route('admin.chat.index'))->assertOk()->assertSee('1 one to one, 1 group')->viewData('stats');
        $this->assertSame(['direct' => 1, 'groups' => 1, 'to_answer' => 1, 'received' => 2, 'files' => 0], $stats);

        $this->get(route('staff.evaluations.index'))->assertOk()->assertSee('To score')->assertSee('Nothing to sign');
    }
}
