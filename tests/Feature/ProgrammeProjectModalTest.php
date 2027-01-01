<?php

namespace Tests\Feature;

use App\Models\Programme;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Programmes and projects are added and edited in tabbed dialogs on their list. */
class ProgrammeProjectModalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::where('slug', 'super-administrator')->firstOrFail());
        $this->actingAs($admin);
    }

    public function test_a_mistake_reopens_the_same_dialog_with_what_was_typed(): void
    {
        $programme = Programme::create(['name' => 'Digital Skills', 'status' => 'active']);
        $project = Project::create(['name' => 'Gulu Hub', 'programme_id' => $programme->id, 'status' => 'active']);
        foreach ([['programmes', 'programme', $programme], ['projects', 'project', $project]] as [$route, $id, $record]) {
            $index = route("admin.{$route}.index");
            $this->get($index)->assertOk()->assertDontSee('data-modal-autoopen', false)->assertSee('id="'.$id.'Create-tabs-dates"', false);

            $bad = ['name' => 'Typed name', 'status' => 'active', 'start_date' => '2027-02-01', 'end_date' => '2027-01-01'];
            $html = $this->followingRedirects()->from($index)->put(route("admin.{$route}.update", $record), $bad + ['_modal' => $id.$record->id])->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, ' data-modal-autoopen'));
            $this->assertMatchesRegularExpression('/id="'.$id.$record->id.'" aria-hidden="true"\s+data-modal-autoopen/', $html);
            $this->assertSame(1, substr_count($html, 'data-error-tab="dates"'));
            $this->assertSame(1, substr_count($html, 'value="Typed name"'));

            $this->followingRedirects()->get(route("admin.{$route}.edit", $record))->assertSee('data-modal-autoopen', false);
            $this->put(route("admin.{$route}.update", $record), ['end_date' => '2027-03-01', '_modal' => 'x'] + $bad)->assertSessionHasNoErrors();
            $this->assertSame('Typed name', $record->fresh()->name);
        }
    }
}
