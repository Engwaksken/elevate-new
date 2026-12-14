<?php

namespace App\Services;

use App\Models\SignatureRequest;
use App\Models\StaffExit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The exit form: a PDF template HR uploads once (or a one-off file at Start
 * Exit) that is sent to the person leaving for e-signature. Signing it sends
 * it back to the HR member who started the exit (the e-signature sender).
 */
class ExitFormService
{
    public const DISK = 'local';
    public const TEMPLATE_PATH = 'hr/exit-form-template.pdf';
    private const SETTING = 'hr.exit_form_template';

    public function __construct(private SettingsService $settings, private SignatureRequestService $signatures)
    {
    }

    /** @return array{name:string, uploaded_at:string}|null */
    public function template(): ?array
    {
        $meta = $this->settings->get(self::SETTING);

        return is_array($meta) && Storage::disk(self::DISK)->exists(self::TEMPLATE_PATH) ? $meta : null;
    }

    public function saveTemplate(UploadedFile $file): void
    {
        Storage::disk(self::DISK)->putFileAs('hr', $file, 'exit-form-template.pdf');
        $this->settings->set(self::SETTING, [
            'name' => mb_substr($file->getClientOriginalName() ?: 'exit-form.pdf', 0, 190),
            'uploaded_at' => now()->toDateTimeString(),
        ], 'json', 'hr');
    }

    public function removeTemplate(): void
    {
        Storage::disk(self::DISK)->delete(self::TEMPLATE_PATH);
        $this->settings->set(self::SETTING, null, 'json', 'hr');
    }

    public function templateResponse()
    {
        $meta = $this->template();
        abort_unless($meta, 404);

        return Storage::disk(self::DISK)->response(self::TEMPLATE_PATH, $meta['name'], [], 'inline');
    }

    /**
     * Send the exit form (the given file, or the saved template) to the person
     * leaving. Returns null when there is nothing to send.
     */
    public function send(StaffExit $exit, User $sender, ?UploadedFile $file = null): ?SignatureRequest
    {
        $exit->loadMissing('employee.user');
        $person = $exit->employee?->user;
        if (! $person) {
            return null;
        }

        if (! $file) {
            $meta = $this->template();
            if (! $meta) {
                return null;
            }
            $file = new UploadedFile(Storage::disk(self::DISK)->path(self::TEMPLATE_PATH), $meta['name'], 'application/pdf', null, true);
        }

        $due = $exit->last_working_date && $exit->last_working_date->isFuture() ? $exit->last_working_date->toDateString() : null;

        $request = $this->signatures->create($sender, $file, [
            'title' => 'Exit form: '.$person->name,
            'message' => 'Please read and complete your exit form, then sign it. It goes back to HR as soon as you sign.',
            'due_date' => $due,
            'signers' => [$person->id],
            'sign_myself' => false,
        ]);

        $exit->forceFill(['exit_form_request_id' => $request->id])->save();

        return $request;
    }
}
