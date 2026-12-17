<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Risk;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Dashboard\StaffWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiskRegisterTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => ucfirst($role)]));

        return $user;
    }

    private function input(User $owner, array $over = []): array
    {
        return $over + ['title' => 'Donor leaves', 'category' => 'Financial', 'likelihood' => 3, 'impact' => 4, 'owner_user_id' => $owner->id,
            'plan' => 'Find more donors', 'review_date' => today()->addMonth()->toDateString(), 'status' => 'open'];
    }

    public function test_a_keeper_adds_a_risk_and_the_owner_is_told(): void
    {
        $admin = $this->staff('super-administrator');
        $owner = $this->staff('librarian');
        $this->actingAs($admin)->post(route('admin.risks.store'), $this->input($owner))->assertSessionHasNoErrors();

        $risk = Risk::sole();
        $this->assertSame(['RISK-'.now()->year.'-001', 12, 'high'], [$risk->reference, $risk->score(), $risk->level()]);
        $this->assertSame(1, UserNotification::where('user_id', $owner->id)->where('type', 'risk_assigned')->count());
        $this->assertTrue(AuditLog::where('auditable_type', Risk::class)->where('action', 'created')->exists());
        $this->get(route('admin.compliance.dashboard'))->assertOk()->assertSee('Donor leaves')->assertSee('Add risk');
        $this->get(route('admin.risks.index', ['level' => 'medium']))->assertOk()->assertDontSee('Donor leaves');
        $this->get(route('admin.risks.index', ['level' => 'high']))->assertOk()->assertSee('Donor leaves');
        $this->get(route('admin.risks.index', ['export' => 'csv']))->assertOk();

        $this->post(route('admin.risks.store'), $this->input($owner, ['review_date' => today()->subDay()->toDateString()]))->assertSessionHasErrors('review_date');
        $this->post(route('admin.risks.store'), $this->input($owner, ['likelihood' => 6, 'plan' => '']))->assertSessionHasErrors(['likelihood', 'plan']);

        $this->delete(route('admin.risks.destroy', $risk))->assertSessionHasNoErrors();
        $this->assertSame(0, Risk::count());
    }

    public function test_an_owner_sees_and_reports_on_their_own_risks_only(): void
    {
        $admin = $this->staff('super-administrator');
        $owner = $this->staff('librarian');
        $make = fn ($n, $user) => Risk::create($this->input($user, ['title' => "Risk $n", 'reference' => "R$n", 'review_date' => today()]));
        $mine = $make(1, $owner);
        $other = $make(2, $admin);

        $this->actingAs($owner)->get(route('admin.risks.index'))->assertOk()->assertSee('Risk 1')->assertDontSee('Risk 2')->assertDontSee('Add risk');
        $this->assertContains('Risks I own due for review', array_column(app(StaffWorkspaceService::class)->myWork($owner), 'label'));
        $this->post(route('admin.risks.store'), $this->input($owner))->assertForbidden();
        $this->delete(route('admin.risks.destroy', $mine))->assertForbidden();
        $change = ['status' => 'closed', 'review_date' => today()->toDateString(), 'title' => 'Hijacked'];
        $this->put(route('admin.risks.update', $other), $change)->assertForbidden();
        $this->put(route('admin.risks.update', $mine), $change)->assertSessionHasErrors('progress');
        $this->put(route('admin.risks.update', $mine), $change + ['progress' => 'Done'])->assertSessionHasNoErrors();
        $mine->refresh();
        $this->assertSame(['Risk 1', 'closed'], [$mine->title, $mine->status]);
        $this->assertNotNull($mine->closed_at);
        $this->assertNotContains('Risks I own due for review', array_column(app(StaffWorkspaceService::class)->myWork($owner), 'label'));

        $this->actingAs($this->staff('librarian'))->get(route('admin.risks.index'))->assertForbidden();
    }
}
