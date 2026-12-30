<?php

namespace Tests\Feature;

use App\Models\{CertificateTemplate, Cohort, Course, Enrolment, Event, Programme, Project, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Each programme or project can have its own certificate design, for its courses or events. */
class CertificateTemplateProgrammeTest extends TestCase
{
    use RefreshDatabase;

    private Programme $digital;
    private Programme $business;
    private Project $keep;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::create(['name' => 'Super Administrator', 'slug' => 'super-administrator']));
        $this->actingAs($admin);
        $this->digital = Programme::create(['name' => 'Digital Skills', 'code' => 'DS']);
        $this->business = Programme::create(['name' => 'Business Growth', 'code' => 'BG']);
        $this->keep = Project::create(['name' => 'KEEP', 'code' => 'KP', 'programme_id' => $this->digital->id]);
    }

    private function template(string $name, string $context, array $more = []): CertificateTemplate
    {
        return CertificateTemplate::create($more + ['name' => $name, 'context_type' => $context, 'is_active' => true, 'background_path' => "$name.png", 'orientation' => 'landscape']);
    }

    public function test_the_most_specific_design_for_a_course_is_used(): void
    {
        $course = Course::create(['title' => 'Coding', 'programme_id' => $this->digital->id, 'project_id' => $this->keep->id]);
        $resolved = fn (?int $user = null) => CertificateTemplate::resolveFor($course->id, null, $user)?->name;

        $this->template('Events only', 'event', ['programme_id' => $this->digital->id]);
        $this->template('Other programme', 'course', ['programme_id' => $this->business->id]);
        $this->assertNull($resolved());
        $this->template('Default', 'default');
        $this->assertSame('Default', $resolved());
        $this->template('Programme', 'course', ['programme_id' => $this->digital->id]);
        $this->assertSame('Programme', $resolved());
        $this->template('Project', 'course', ['programme_id' => $this->digital->id, 'project_id' => $this->keep->id]);
        $this->template('Newer programme', 'course', ['programme_id' => $this->digital->id]);
        $this->assertSame('Project', $resolved());
        $this->template('Course', 'course')->courses()->attach($course);
        $this->assertSame('Course', $resolved());

        // The same course run for another programme: the participant's cohort decides.
        $this->template('Course for business', 'course', ['programme_id' => $this->business->id])->courses()->attach($course);
        $this->assertSame('Course', $resolved());
        $learner = User::factory()->create(['user_type' => 'participant']);
        $cohort = Cohort::create(['name' => 'Growth 1', 'code' => 'G1', 'programme_id' => $this->business->id]);
        Enrolment::create(['user_id' => $learner->id, 'course_id' => $course->id, 'cohort_id' => $cohort->id, 'status' => 'completed']);
        $this->assertSame('Course for business', $resolved($learner->id));
    }

    public function test_an_event_uses_the_design_of_its_programme_or_project(): void
    {
        $event = Event::create(['title' => 'Summit', 'event_type' => 'workshop', 'starts_at' => now(), 'delivery_mode' => 'physical']);
        $this->template('Default', 'default');
        $this->template('KEEP events', 'event', ['programme_id' => $this->digital->id, 'project_id' => $this->keep->id]);
        $this->assertSame('Default', CertificateTemplate::resolveFor(null, $event->id)->name);

        $form = ['title' => 'Summit', 'event_type' => 'workshop', 'starts_at' => now()->toDateTimeString(), 'delivery_mode' => 'physical', 'project_id' => $this->keep->id];
        $this->put(route('admin.events.update', $event), $form + ['programme_id' => $this->business->id])->assertSessionHasErrors('project_id');
        $this->put(route('admin.events.update', $event), $form)->assertSessionHasNoErrors();
        // The project brings its programme.
        $this->assertSame([$this->digital->id, $this->keep->id], [(int) $event->fresh()->programme_id, (int) $event->fresh()->project_id]);
        $this->assertSame('KEEP events', CertificateTemplate::resolveFor(null, $event->id)->name);
        $this->get(route('admin.events.view', $event))->assertOk()->assertSee('KEEP events')->assertSee('the design for KEEP');

        // Without its own choice an event follows its cohort.
        $cohort = Cohort::create(['name' => 'K1', 'code' => 'K1', 'programme_id' => $this->digital->id, 'project_id' => $this->keep->id]);
        $event->update(['programme_id' => null, 'project_id' => null, 'cohort_id' => $cohort->id]);
        $this->assertSame('KEEP events', CertificateTemplate::resolveFor(null, $event->id)->name);
    }

    public function test_templates_are_created_edited_and_filtered_by_programme_and_project(): void
    {
        $course = Course::create(['title' => 'Coding', 'project_id' => $this->keep->id]);
        Course::create(['title' => 'Sales']);
        $form = ['name' => 'KEEP design', 'context_type' => 'course', 'orientation' => 'portrait', 'project_id' => $this->keep->id];
        $store = route('admin.elearning.certificates.templates.store');
        $image = fn () => UploadedFile::fake()->image('b.png');

        $this->post($store, ['project_id' => null, 'background' => $image()] + $form)->assertSessionHasErrors('course_ids');
        $this->post($store, ['context_type' => 'event', 'project_id' => null, 'background' => $image()] + $form)->assertSessionHasErrors('event_id');
        $this->post($store, $form + ['programme_id' => $this->business->id, 'background' => $image()])->assertSessionHasErrors('project_id');
        $this->assertCount(0, Storage::disk('public')->allFiles());

        $this->post($store, $form + ['background' => $image()])->assertSessionHasNoErrors();
        $template = CertificateTemplate::sole();
        $this->assertSame($this->digital->id, (int) $template->programme_id);
        $this->assertSame($template->id, CertificateTemplate::resolveFor($course->id)?->id);

        $index = route('admin.elearning.certificates.templates.index');
        $this->get($index)->assertOk()->assertSee('KEEP design')->assertSee('All courses')->assertSee('1 / 2');
        $this->get($index.'?programme_id='.$this->business->id)->assertOk()->assertDontSee('KEEP design')->assertSee('No templates match these filters');
        $this->get($index.'?project_id='.$this->keep->id)->assertOk()->assertSee('KEEP design');
        $this->assertStringContainsString('KEEP', $this->get($index.'?export=csv')->streamedContent());

        // Editing keeps the image and field positions unless a new image is given.
        $template->update(['layout' => ['kept' => true]]);
        $image1 = $template->background_path;
        $update = route('admin.elearning.certificates.templates.update', $template);
        $this->put($update, ['name' => 'Growth design', 'context_type' => 'default', 'orientation' => 'landscape', 'programme_id' => $this->business->id])->assertSessionHasNoErrors();
        $template->refresh();
        $this->assertSame(['Growth design', 'default', $this->business->id, null, $image1, ['kept' => true]],
            [$template->name, $template->context_type, (int) $template->programme_id, $template->project_id, $template->background_path, $template->layout]);
        Storage::disk('public')->assertExists($image1);
        // A default for one programme is not the default for everyone.
        $this->get($index)->assertSee('No default template');
        $this->assertNull(CertificateTemplate::resolveFor($course->id));

        $this->put($update, ['name' => 'Growth design', 'context_type' => 'default', 'orientation' => 'landscape', 'background' => $image()])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($image1);
        Storage::disk('public')->assertExists($template->fresh()->background_path);

        $this->actingAs(User::factory()->create(['user_type' => 'participant', 'status' => 'active']))
            ->put($update, ['name' => 'No'])->assertForbidden();
    }
}
