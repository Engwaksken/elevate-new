<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentQuestion extends Model
{
    protected $fillable = [
        'assessment_id','question_type','question_text','options','correct_answer','marks','position'
    ];
    protected $casts = ['options'=>'array','correct_answer'=>'array','marks'=>'decimal:2'];

    /** @return array<int, string> Option keys that count as correct (usually one). */
    public function correctKeys(): array
    {
        $answer = (array) $this->correct_answer;

        return array_map('strval', array_values($answer['values'] ?? (isset($answer['value']) ? [$answer['value']] : [])));
    }

    /** The correct answers as participants read them. @return array<int, string> */
    public function correctTexts(): array
    {
        return array_map(fn (string $key) => (string) ($this->options[$key] ?? $key), $this->correctKeys());
    }

    /**
     * Whether a submitted multiple-choice or true/false answer is right. The quiz page sends the
     * option's text when options are a plain list, and its key otherwise; older saved forms sent keys.
     */
    public function accepts(mixed $submitted): bool
    {
        if (! is_scalar($submitted) || (string) $submitted === '') {
            return false;
        }
        $submitted = trim((string) $submitted);
        $same = fn (string $a, string $b) => mb_strtolower(trim($a)) === mb_strtolower($b);

        // Text first: with options "3, 1, 2" the answer "1" means the option that reads 1.
        $isText = collect($this->options ?? [])->contains(fn ($option) => $same((string) $option, $submitted));

        return collect($isText ? $this->correctTexts() : $this->correctKeys())->contains(fn (string $right) => $same($right, $submitted));
    }

    public function assessment(){ return $this->belongsTo(Assessment::class); }
}
