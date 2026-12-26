<?php

namespace Tests\Feature;

use App\Models\Resume;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every form that waits for AI tells the person that it is working (resources/js/ai-thinking.js). */
class AiThinkingIndicatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_ai_form_shows_the_thinking_message(): void
    {
        $routes = 'career\.resume\.ai\.(?:summary|improve|ats|tailor)|career\.cover-letter\.(?:ai\.improve|generate)|submissions\.ai-mark|recruitment\.(?:applicant\.screen|screen|questions\.suggest|bulk)';
        $found = 0;
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all("/<form[^\n]*?route\('[a-z.]*(?:{$routes})'[^\n]*?\}\}\"[^>\n]*>/", $file->getContents(), $forms);
            foreach ($forms[0] as $form) {
                $found++;
                $this->assertStringContainsString('data-ai-thinking="', $form, $file->getRelativePathname());
            }
        }
        $this->assertSame(11, $found);
    }

    public function test_the_resume_page_has_the_messages(): void
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'student'], ['name' => 'Student']));
        $resume = Resume::create(['user_id' => $user->id, 'title' => 'My resume', 'full_name' => 'Amina']);

        $this->actingAs($user)->get(route('career.resume.edit', $resume))->assertOk()
            ->assertSee('data-ai-thinking="Reading your resume"', false)
            ->assertSee('data-ai-thinking="Comparing your resume with the job"', false);
    }
}
