<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Instructors download an Excel template, fill it in and upload many questions at once. */
class QuestionSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Assessment $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));
        $this->course = Course::create(['title' => 'Business', 'slug' => 'business', 'code' => 'B1', 'status' => 'published']);
        $this->quiz = Assessment::create(['course_id' => $this->course->id, 'title' => 'Quiz 1', 'type' => 'quiz', 'max_attempts' => 5, 'pass_mark' => 50, 'is_published' => true]);
        $this->actingAs($admin);
    }

    private function sheet(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'quiz');
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'questions.xlsx', null, null, true);
    }

    private function upload(UploadedFile $file)
    {
        return $this->post(route('instructor.courses.assessments.questions.import', [$this->course, $this->quiz]), ['questions_file' => $file]);
    }

    public function test_the_downloaded_template_can_be_uploaded_as_it_is(): void
    {
        $response = $this->get(route('instructor.courses.assessments.questions.template', [$this->course, $this->quiz]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->getContent());

        $sheet = IOFactory::load($path)->getSheet(0);
        $this->assertSame('Question Text', $sheet->getCell('B2')->getValue());
        $this->assertSame('1,4', $sheet->getCell('G3')->getValue());

        $this->upload(new UploadedFile($path, 'quiz-questions-template.xlsx', null, null, true))
            ->assertSessionHasNoErrors()->assertSessionHas('success', '3 question(s) imported.');
        $this->assertSame(['multiple_choice', 'true_false', 'short_text'], $this->quiz->questions()->pluck('question_type')->all());
        $this->assertSame(['4', 'Four'], $this->quiz->questions()->first()->correctTexts());
    }

    public function test_a_blooket_file_works(): void
    {
        $this->upload($this->sheet([
            ['Blooket Import Template'],
            ['Question #', 'Question Text', 'Answer 1', 'Answer 2', "Answer 3 \n(Optional)", "Answer 4 \n(Optional)", "Time Limit (sec) \n(Max: 300 Seconds)", "Correct Answer(s) \n(Only Include Answer #)"],
            [1, "What's 2 + 2?", 4, 3, 1, 'Four', 20, '1,4'],
            [2, "What's 3 - 3?", 3, 0, null, null, 15, 2],
            [3, null, null, null, null, null, null, null],
        ]))->assertSessionHasNoErrors()->assertSessionHas('success', '2 question(s) imported.');

        [$first, $second] = $this->quiz->questions()->get()->all();
        $this->assertSame(['4', 'Four'], $first->correctTexts());
        $this->assertEquals(1, $first->marks);
        $this->assertSame(['0'], $second->correctTexts());
    }

    public function test_mistakes_are_listed_by_row_and_nothing_is_added(): void
    {
        $this->upload($this->sheet([
            ['Question Text', 'Answer 1', 'Answer 2', 'Answer 3', 'Correct Answer(s)', 'Marks'],
            ['Good?', 'Yes', 'No', null, 1, 1],
            ['No such answer', 'Yes', 'No', null, 3, 1],
            ['Only one', 'Yes', null, null, 1, 1],
            [null, 'Yes', 'No', null, 1, 1],
            ['Bad marks', 'Yes', 'No', null, 1, 'lots'],
        ]))->assertSessionHasErrors('questions_file');

        $message = session('errors')->first('questions_file');
        foreach (['Row 3', 'Row 4', 'Row 5', 'Row 6'] as $row) {
            $this->assertStringContainsString($row, $message);
        }
        $this->assertStringNotContainsString('Row 2', $message);
        $this->assertSame(0, $this->quiz->questions()->count());

        $this->upload(UploadedFile::fake()->createWithContent('q.xlsx', 'not a spreadsheet'))->assertSessionHasErrors('questions_file');
        $this->upload($this->sheet([['Name', 'Email'], ['A', 'a@b.c']]))->assertSessionHasErrors('questions_file');
    }

    public function test_right_answers_earn_the_marks_when_a_participant_submits(): void
    {
        $this->upload($this->sheet([
            ['Question Text', 'Answer 1', 'Answer 2', 'Answer 3', 'Answer 4', 'Correct Answer(s)', 'Marks'],
            ["What's 2 + 2?", 4, 3, 1, 'Four', '1,4', 2],
            ['Which is one?', 3, 1, 2, null, '2', 2],
            ['The sun is a star.', 'True', 'False', null, null, 1, 1],
        ]))->assertSessionHasNoErrors();
        $participant = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        $participant->roles()->attach(Role::firstOrCreate(['slug' => 'student'], ['name' => 'Student']));
        Enrolment::create(['user_id' => $participant->id, 'course_id' => $this->course->id, 'status' => 'enrolled']);
        [$sum, $one, $star] = $this->quiz->questions()->get()->all();

        // The values the page really sends are used, so the page and the marking cannot drift apart.
        $html = $this->actingAs($participant)->get(route('learning.assessment.show', $this->quiz))->assertOk()->getContent();
        $value = function ($question, string $label) use ($html) {
            $this->assertSame(1, preg_match('/name="answers\['.$question->id.'\]" value="([^"]*)"> '.preg_quote($label, '/').'<\/label>/', $html, $m));

            return $m[1];
        };
        $score = function (string $a, string $b, string $c) use ($sum, $one, $star, $value) {
            $this->post(route('learning.assessment.submit', $this->quiz), ['answers' => [
                $sum->id => $value($sum, $a), $one->id => $value($one, $b), $star->id => $value($star, $c),
            ]])->assertSessionHasNoErrors();

            return (float) AssessmentAttempt::latest('id')->first()->score;
        };

        $this->assertSame(5.0, $score('4', '1', 'True'));
        $this->assertSame(5.0, $score('Four', '1', 'True'));
        $this->assertSame(0.0, $score('3', '3', 'False'));
        $this->assertSame(2.0, $score('1', '1', 'False'));
    }

    public function test_the_page_shows_the_upload_and_every_correct_answer(): void
    {
        $this->upload($this->sheet([['Question Text', 'Answer 1', 'Answer 2', 'Answer 3', 'Correct Answer(s)'], ['Pick a fruit', 'Mango', 'Stone', 'Banana', '1,3']]));
        $question = $this->quiz->questions()->firstOrFail();

        $this->get(route('instructor.courses.manage', [$this->course, 'tab' => 'quizzes']))->assertOk()
            ->assertSee('Download template')->assertSee('Mango | Banana');

        // Saving the edit form unchanged keeps both correct answers.
        $this->put(route('instructor.courses.assessments.questions.update', [$this->course, $this->quiz, $question]), [
            'question_type' => 'multiple_choice', 'question_text' => 'Pick a fruit', 'options_text' => "Mango\nStone\nBanana", 'correct_value' => 'Mango | Banana', 'marks' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Mango', 'Banana'], $question->fresh()->correctTexts());
    }
}
