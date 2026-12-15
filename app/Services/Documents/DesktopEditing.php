<?php

namespace App\Services\Documents;

use App\Models\DocumentEditSession;
use App\Models\DocumentFile;
use App\Models\DocumentShare;
use App\Models\User;
use App\Services\DocumentAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Open in desktop app" for document library files.
 *
 * Office (and LibreOffice) can open a file straight from a WebDAV address and save
 * back to it. Each person gets a private link per file (a random token, stored only
 * as a hash) that expires after a working day. Every save from the app becomes a new
 * version, except quick successive saves, which update the version they just made.
 */
class DesktopEditing
{
    public const DISK = 'local';

    public const HOURS = 12;

    /** Saves within this many minutes of the last one update that version instead of adding another. */
    public const COALESCE_MINUTES = 15;

    /** extension => Office URI scheme */
    public const APPS = [
        'docx' => 'ms-word', 'doc' => 'ms-word', 'docm' => 'ms-word', 'dotx' => 'ms-word', 'rtf' => 'ms-word', 'odt' => 'ms-word',
        'xlsx' => 'ms-excel', 'xls' => 'ms-excel', 'xlsm' => 'ms-excel', 'csv' => 'ms-excel', 'ods' => 'ms-excel',
        'pptx' => 'ms-powerpoint', 'ppt' => 'ms-powerpoint', 'pptm' => 'ms-powerpoint', 'ppsx' => 'ms-powerpoint', 'odp' => 'ms-powerpoint',
    ];

    public const APP_NAMES = ['ms-word' => 'Word', 'ms-excel' => 'Excel', 'ms-powerpoint' => 'PowerPoint'];

    public static function supports(DocumentFile $file): bool
    {
        return isset(self::APPS[strtolower((string) $file->extension)]);
    }

    public static function appName(DocumentFile $file): string
    {
        return self::APP_NAMES[self::APPS[strtolower((string) $file->extension)] ?? ''] ?? 'the desktop app';
    }

    /** @return array{session: DocumentEditSession, url: string, office: string} */
    public function start(DocumentFile $file, User $user): array
    {
        $token = Str::random(48);
        $session = DocumentEditSession::create([
            'token_hash' => hash('sha256', $token),
            'document_file_id' => $file->id,
            'user_id' => $user->id,
            'expires_at' => now()->addHours(self::HOURS),
        ]);
        DocumentEditSession::where('expires_at', '<', now()->subDay())->delete(); // tidy old links

        $url = route('dav.file', ['token' => $token, 'name' => self::fileName($file)]);
        $scheme = self::APPS[strtolower((string) $file->extension)];

        return ['session' => $session, 'url' => $url, 'office' => $scheme.':ofe|u|'.$url];
    }

    /** The session for a token, if it is still valid and its person may still edit the file. */
    public function resolve(string $token): ?DocumentEditSession
    {
        $session = DocumentEditSession::with(['file', 'user'])->where('token_hash', hash('sha256', $token))->first();
        if (! $session || $session->expires_at->isPast() || ! $session->file || ! $session->user || ! $session->user->isActive()) {
            return null;
        }

        $role = (new DocumentAccessService())->fileRole($session->user, $session->file);

        return DocumentAccessService::allows($role, DocumentShare::EDIT) ? $session : null;
    }

    /** Someone else holds a current lock on the file. */
    public function lockedByOther(DocumentEditSession $session): ?DocumentEditSession
    {
        return DocumentEditSession::with('user:id,name')
            ->where('document_file_id', $session->document_file_id)
            ->where('id', '!=', $session->id)
            ->where('locked_until', '>', now())
            ->where('user_id', '!=', $session->user_id)
            ->first();
    }

    /** Save what the desktop app sent as the file's new content. */
    public function save(DocumentEditSession $session, string $contents): DocumentFile
    {
        $file = $session->file;

        DB::transaction(function () use ($session, $file, $contents) {
            $file->refresh();
            $size = strlen($contents);
            $quickResave = $session->last_version === (int) $file->version
                && $session->last_saved_at?->gt(now()->subMinutes(self::COALESCE_MINUTES));

            if ($quickResave) {
                // Keep one version per editing burst: overwrite the version this session just made.
                Storage::disk(self::DISK)->put($file->path, $contents);
                $file->versions()->where('version', $file->version)->update(['size' => $size]);
                $file->update(['size' => $size, 'updated_by' => $session->user_id]);
            } else {
                $ext = strtolower((string) $file->extension);
                $path = 'documents/'.$file->department_id.'/'.Str::uuid().($ext ? '.'.$ext : '');
                Storage::disk(self::DISK)->put($path, $contents);
                $next = $file->version + 1;
                $file->versions()->create([
                    'version' => $next, 'path' => $path, 'size' => $size, 'mime_type' => $file->mime_type,
                    'comment' => 'Saved from '.self::appName($file), 'uploaded_by' => $session->user_id,
                ]);
                $file->update(['path' => $path, 'size' => $size, 'version' => $next, 'updated_by' => $session->user_id]);
            }

            $session->update(['saves' => $session->saves + 1, 'last_version' => $file->version, 'last_saved_at' => now()]);
        });

        if ($file->folder) {
            $ids = array_map(fn ($f) => $f->id, $file->folder->ancestry());
            \App\Models\DocumentFolder::whereIn('id', $ids)->update(['updated_at' => now(), 'updated_by' => $session->user_id]);
        }

        return $file;
    }

    /** File name for the URL: Office shows it in the title bar and uses its extension. */
    public static function fileName(DocumentFile $file): string
    {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|#%]+/', ' ', (string) $file->name)) ?: 'document';
        $ext = strtolower((string) $file->extension);

        return $ext && ! str_ends_with(strtolower($name), '.'.$ext) ? $name.'.'.$ext : $name;
    }
}
