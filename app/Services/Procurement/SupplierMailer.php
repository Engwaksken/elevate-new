<?php

namespace App\Services\Procurement;

use App\Mail\SystemMail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails a supplier, usually with a PDF, with replies going to the staff member who sent it. */
class SupplierMailer
{
    /**
     * Returns false when the email did not go out.
     *
     * @param  list<?string>  $lines
     * @param  (callable(): string)|null  $pdf
     * @param  list<array{data:string,name:string,mime:string}>  $files  More files to attach.
     */
    public function send(Supplier $supplier, string $email, User $by, string $heading, array $lines, ?callable $pdf = null, string $file = '', array $files = []): bool
    {
        try {
            $mail = new SystemMail(
                subjectLine: $heading.' from '.config('organisation.name'),
                heading: $heading,
                lines: array_values(array_filter($lines)),
                greeting: 'Dear '.($supplier->contact_person ?: $supplier->name),
                files: [...($pdf ? [['data' => $pdf(), 'name' => $file, 'mime' => 'application/pdf']] : []), ...$files],
                footer: "Questions? Reply to this email to reach {$by->name}.",
            );
            Mail::to($email)->send($mail->replyTo($by->email, $by->name));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        // Read after sending, once saved mail settings apply. The "log" mailer never delivers.
        return config('mail.default') !== 'log';
    }
}
