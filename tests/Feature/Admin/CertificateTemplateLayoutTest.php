<?php

namespace Tests\Feature\Admin;

use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Role;
use App\Models\User;
use App\Services\CertificatePdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CertificateTemplateLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $role = Role::firstOrCreate(['slug' => 'super-administrator'], ['name' => 'Super Administrator']);
        $user->roles()->attach($role);

        $this->actingAs($user);

        return $user;
    }

    private function template(array $layout = []): CertificateTemplate
    {
        return CertificateTemplate::create([
            'name' => 'Default',
            'context_type' => 'default',
            'background_path' => 'certificate-templates/background.png',
            'orientation' => 'landscape',
            'is_active' => true,
            'layout' => $layout ?: null,
        ]);
    }

    /** The HTML the course certificate PDF is drawn from. */
    private function certificateHtml(User $user, Course $course): string
    {
        $html = '';
        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('output')->andReturn('%PDF');
        Pdf::shouldReceive('loadHTML')->andReturnUsing(function (string $rendered) use (&$html, $pdf) {
            $html = $rendered;

            return $pdf;
        });

        app(CertificatePdfService::class)->preview($user, $course);

        return $html;
    }

    public function test_only_name_course_and_dates_can_be_placed(): void
    {
        $this->assertSame(['name', 'course', 'start_period', 'end_period'], array_keys(CertificateTemplate::fieldDefinitions()));

        $layout = $this->template()->fieldLayout();
        foreach (['certificate_number', 'participant_id', 'issued'] as $removed) {
            $this->assertArrayNotHasKey($removed, $layout);
        }
        $this->assertTrue($layout['name']['enabled']);
    }

    public function test_admin_can_save_a_custom_layout_but_dates_have_no_labels(): void
    {
        $this->admin();
        Storage::fake('public');
        Storage::disk('public')->put('certificate-templates/background.png', 'x');

        $template = $this->template();

        $this->put(route('admin.elearning.certificates.templates.design.update', $template), [
            'layout' => [
                'name' => ['enabled' => '1', 'x' => 50, 'y' => 40, 'width' => 80, 'font_size' => 40, 'color' => '#800000', 'bold' => '1'],
                'start_period' => ['enabled' => '1', 'x' => 20, 'y' => 85, 'width' => 30, 'align' => 'left', 'prefix' => 'Start: '],
                'end_period' => ['enabled' => '1', 'x' => 80, 'y' => 85, 'width' => 30, 'align' => 'right', 'prefix' => 'End: '],
            ],
        ])->assertRedirect();

        $saved = $template->fresh()->fieldLayout();

        $this->assertSame(40.0, (float) $saved['name']['font_size']);
        $this->assertTrue((bool) $saved['name']['bold']);
        $this->assertSame('#800000', $saved['name']['color']);
        $this->assertSame('left', $saved['start_period']['align']);
        $this->assertSame('', $saved['start_period']['prefix']);
        $this->assertSame('', $saved['end_period']['prefix']);
    }

    public function test_the_certificate_prints_only_full_name_course_and_bare_dates(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('certificate-templates/background.png', 'x');
        // An older saved design with labels and the fields that are no longer printed.
        $this->template([
            'start_period' => ['enabled' => true, 'prefix' => 'Start: '],
            'end_period' => ['enabled' => true, 'prefix' => 'End: '],
            'certificate_number' => ['enabled' => true],
            'participant_id' => ['enabled' => true],
            'issued' => ['enabled' => true],
        ]);

        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'name' => 'Jane Achieng']);
        $course = Course::create(['title' => 'Digital Marketing', 'status' => 'published']);
        Enrolment::create([
            'course_id' => $course->id, 'user_id' => $user->id, 'status' => 'completed',
            'started_at' => '2026-01-05', 'completed_at' => '2026-06-30',
        ]);

        $html = $this->certificateHtml($user, $course);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)));

        $this->assertStringContainsString('Jane Achieng', $text);
        $this->assertStringContainsString('Digital Marketing', $text);
        $this->assertStringContainsString('05 Jan 2026', $text);
        $this->assertStringContainsString('30 Jun 2026', $text);

        foreach (['Start:', 'End:', 'Issued', 'Certificate of Completion', CertificatePdfService::PREVIEW_NUMBER] as $absent) {
            $this->assertStringNotContainsString($absent, $text);
        }
        $enrolmentCode = Enrolment::where('user_id', $user->id)->value('enrolment_code');
        if ($enrolmentCode) {
            $this->assertStringNotContainsString($enrolmentCode, $text);
        }
    }
}
