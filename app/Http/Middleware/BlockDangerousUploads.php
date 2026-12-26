<?php

namespace App\Http\Middleware;

use App\Services\SecurityEventService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses files a web server could run as a program, on every upload form.
 * Uploading a PHP file is the most common way PHP sites are taken over.
 */
class BlockDangerousUploads
{
    /** Refused anywhere in the name ("photo.php.jpg" runs on some servers). */
    private const PHP = '/\.(php\d*|phtml|phps|phar|pht|phtm)(\.|$)/i';

    private const LAST = '/(\.(cgi|pl|py|rb|asp|aspx|ashx|asmx|cer|jsp|jspx|cfm|shtml|shtm|sh|bash|exe|msi|bat|cmd|com|scr|ps1|vbs|jar|dll)|(^|\/)\.(htaccess|htpasswd|user\.ini|env))$/i';

    public function handle(Request $request, Closure $next): Response
    {
        foreach (Arr::dot($request->allFiles()) as $field => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            // Trailing dots and spaces are dropped by some systems when the file is saved.
            $name = rtrim(str_replace("\0", '', $file->getClientOriginalName()), '. ');
            if (preg_match(self::PHP, $name) || preg_match(self::LAST, $name)) {
                rescue(fn () => app(SecurityEventService::class)->record('upload_blocked', 'high', [
                    'file' => mb_substr($name, 0, 190), 'page' => $request->path(),
                ]));

                // Pages show the message under "files", not "files.0", so give it under both names.
                $message = "\"{$name}\" can't be uploaded: this type of file is blocked for security.";

                throw ValidationException::withMessages([
                    (string) $field => $message,
                    strtok((string) $field, '.') => $message,
                ]);
            }
        }

        return $next($request);
    }
}
