<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DocumentEditSession;
use App\Models\DocumentFile;
use App\Services\Documents\DesktopEditing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Minimal WebDAV (class 1 and 2) for one file, used by "Open in desktop app".
 * Word, Excel and PowerPoint use OPTIONS, PROPFIND, LOCK, GET, PUT and UNLOCK.
 * The private token in the path is the only credential, so these routes run
 * without the session, cookies or CSRF (see routes/dav.php).
 */
class DocumentDavController extends Controller
{
    private const MAX_BYTES = 52428800; // 50 MB, as for uploads

    public function __construct(private DesktopEditing $editing) {}

    public function handle(Request $request, string $token, ?string $name = null): Response
    {
        $session = $this->editing->resolve($token);
        if (! $session) {
            return $this->text(404, 'This editing link has expired or you no longer have edit access. Open the file again from the document library.');
        }

        $file = $session->file;
        $isFile = $name !== null && $name !== '';
        if ($isFile && rawurldecode($name) !== $this->fileName($file)) {
            // Only the one file lives here. Refuse "Save as" to another name or temporary files.
            return in_array($request->getMethod(), ['GET', 'HEAD', 'PROPFIND'], true) ? $this->text(404, 'Not found') : $this->text(403, 'Only the opened file can be saved here.');
        }

        return match ($request->getMethod()) {
            'OPTIONS' => $this->options(),
            'GET', 'HEAD' => $isFile ? $this->get($request, $file) : $this->text(405, 'Open the file, not the folder.'),
            'PROPFIND' => $this->propfind($request, $session, $token, $isFile),
            'PROPPATCH' => $this->proppatch($request),
            'LOCK' => $isFile ? $this->lock($request, $session) : $this->text(403, 'Forbidden'),
            'UNLOCK' => $this->unlock($session),
            'PUT' => $isFile ? $this->put($request, $session) : $this->text(403, 'Forbidden'),
            default => $this->text(403, 'This action is not available for library files.'),
        };
    }

    private function options(): Response
    {
        return response('', 200, [
            'DAV' => '1, 2',
            'MS-Author-Via' => 'DAV',
            'Allow' => 'OPTIONS, GET, HEAD, PUT, PROPFIND, PROPPATCH, LOCK, UNLOCK',
            'Content-Length' => '0',
        ]);
    }

    private function get(Request $request, DocumentFile $file): Response
    {
        $disk = Storage::disk(DesktopEditing::DISK);
        if (! $disk->exists($file->path)) {
            return $this->text(404, 'The file is missing from storage.');
        }
        $headers = [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
            'Content-Length' => (string) $disk->size($file->path),
            'Last-Modified' => $file->updated_at?->toRfc7231String(),
            'ETag' => $this->etag($file),
            'Cache-Control' => 'no-store',
        ];

        if ($request->isMethod('HEAD')) {
            return response('', 200, $headers);
        }

        return response()->stream(function () use ($disk, $file) {
            $stream = $disk->readStream($file->path);
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }

    private function propfind(Request $request, DocumentEditSession $session, string $token, bool $isFile): Response
    {
        $file = $session->file;
        $fileHref = '/dav/'.$token.'/'.rawurlencode($this->fileName($file));
        $folderHref = '/dav/'.$token.'/';
        $depth = $request->header('Depth', 'infinity');

        $responses = $isFile
            ? [$this->fileResponse($fileHref, $session)]
            : array_merge([$this->folderResponse($folderHref)], $depth === '0' ? [] : [$this->fileResponse($fileHref, $session)]);

        return $this->xml(207, '<D:multistatus xmlns:D="DAV:">'.implode('', $responses).'</D:multistatus>');
    }

    private function fileResponse(string $href, DocumentEditSession $session): string
    {
        $file = $session->file;
        $lock = $this->activeLock($session);

        return '<D:response><D:href>'.e(url($href)).'</D:href><D:propstat><D:prop>'
            .'<D:displayname>'.e($this->fileName($file)).'</D:displayname>'
            .'<D:getcontentlength>'.(int) $file->size.'</D:getcontentlength>'
            .'<D:getcontenttype>'.e($file->mime_type ?: 'application/octet-stream').'</D:getcontenttype>'
            .'<D:getlastmodified>'.e($file->updated_at?->toRfc7231String()).'</D:getlastmodified>'
            .'<D:creationdate>'.e($file->created_at?->toIso8601ZuluString()).'</D:creationdate>'
            .'<D:getetag>'.e($this->etag($file)).'</D:getetag>'
            .'<D:resourcetype/>'
            .'<D:supportedlock><D:lockentry><D:lockscope><D:exclusive/></D:lockscope><D:locktype><D:write/></D:locktype></D:lockentry></D:supportedlock>'
            .'<D:lockdiscovery>'.($lock ? $this->activeLockXml($lock, url($href)) : '').'</D:lockdiscovery>'
            .'</D:prop><D:status>HTTP/1.1 200 OK</D:status></D:propstat></D:response>';
    }

    private function folderResponse(string $href): string
    {
        return '<D:response><D:href>'.e(url($href)).'</D:href><D:propstat><D:prop>'
            .'<D:displayname>Document library</D:displayname><D:resourcetype><D:collection/></D:resourcetype>'
            .'<D:getlastmodified>'.e(now()->toRfc7231String()).'</D:getlastmodified>'
            .'</D:prop><D:status>HTTP/1.1 200 OK</D:status></D:propstat></D:response>';
    }

    /** Accept property updates (Office sets Windows file attributes) without storing them. */
    private function proppatch(Request $request): Response
    {
        $props = '';
        if (preg_match_all('/<(?:[A-Za-z0-9_-]+:)?(?:set|remove)\b[^>]*>.*?<(?:[A-Za-z0-9_-]+:)?prop\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_-]+:)?prop>/s', (string) $request->getContent(), $m)) {
            foreach ($m[1] as $block) {
                preg_match_all('/<([A-Za-z0-9_-]+:)?([A-Za-z0-9_.-]+)(\s+xmlns(?::[A-Za-z0-9_-]+)?="([^"]*)")?/', $block, $names, PREG_SET_ORDER);
                foreach ($names as $n) {
                    $ns = $n[4] ?? '';
                    $props .= $ns !== '' ? '<x:'.$n[2].' xmlns:x="'.e($ns).'"/>' : '<D:'.$n[2].'/>';
                }
            }
        }

        return $this->xml(207, '<D:multistatus xmlns:D="DAV:"><D:response><D:href>'.e($request->url()).'</D:href><D:propstat><D:prop>'.$props.'</D:prop><D:status>HTTP/1.1 200 OK</D:status></D:propstat></D:response></D:multistatus>');
    }

    private function lock(Request $request, DocumentEditSession $session): Response
    {
        if ($other = $this->editing->lockedByOther($session)) {
            return $this->text(423, 'The file is open for editing by '.($other->user?->name ?? 'someone else').'.');
        }

        $timeout = 3600;
        if (preg_match('/Second-(\d+)/i', (string) $request->header('Timeout'), $t)) {
            $timeout = max(60, min(3600, (int) $t[1]));
        }

        // A LOCK with no body refreshes the existing lock.
        $isRefresh = trim((string) $request->getContent()) === '' && $session->lock_token;
        $session->update([
            'lock_token' => $isRefresh ? $session->lock_token : 'opaquelocktoken:'.Str::uuid(),
            'locked_until' => now()->addSeconds($timeout),
        ]);

        $owner = '';
        if (preg_match('/<(?:[A-Za-z0-9_-]+:)?owner\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_-]+:)?owner>/s', (string) $request->getContent(), $o)) {
            $owner = trim(strip_tags($o[1]));
        }

        return $this->xml(200, '<D:prop xmlns:D="DAV:"><D:lockdiscovery>'.$this->activeLockXml($session, $request->url(), $owner ?: $session->user->name, $timeout).'</D:lockdiscovery></D:prop>', [
            'Lock-Token' => '<'.$session->lock_token.'>',
        ]);
    }

    private function unlock(DocumentEditSession $session): Response
    {
        $session->update(['lock_token' => null, 'locked_until' => null]);

        return response('', 204);
    }

    private function put(Request $request, DocumentEditSession $session): Response
    {
        if ($other = $this->editing->lockedByOther($session)) {
            return $this->text(423, 'The file is open for editing by '.($other->user?->name ?? 'someone else').'.');
        }
        $contents = (string) $request->getContent();
        if (strlen($contents) > self::MAX_BYTES) {
            return $this->text(413, 'The file is larger than 50 MB.');
        }
        if ($contents === '' && (int) $request->header('Content-Length', 0) === 0 && $session->file->size > 0) {
            // Some clients create an empty placeholder before the real save; keep the content.
            return response('', 204, ['ETag' => $this->etag($session->file)]);
        }

        $file = $this->editing->save($session, $contents);
        app(\App\Services\AuditService::class)->log('documents', 'saved_from_desktop', $file, [], ['version' => $file->version, 'user_id' => $session->user_id]);

        return response('', 204, ['ETag' => $this->etag($file->fresh())]);
    }

    private function activeLock(DocumentEditSession $session): ?DocumentEditSession
    {
        return $session->locked_until?->isFuture() ? $session : null;
    }

    private function activeLockXml(DocumentEditSession $session, string $root, ?string $owner = null, ?int $timeout = null): string
    {
        $timeout ??= max(0, (int) now()->diffInSeconds($session->locked_until, false));

        return '<D:activelock><D:locktype><D:write/></D:locktype><D:lockscope><D:exclusive/></D:lockscope><D:depth>0</D:depth>'
            .'<D:owner>'.e($owner ?? $session->user?->name).'</D:owner><D:timeout>Second-'.$timeout.'</D:timeout>'
            .'<D:locktoken><D:href>'.e($session->lock_token).'</D:href></D:locktoken>'
            .'<D:lockroot><D:href>'.e($root).'</D:href></D:lockroot></D:activelock>';
    }

    private function fileName(DocumentFile $file): string
    {
        return DesktopEditing::fileName($file);
    }

    private function etag(DocumentFile $file): string
    {
        return '"'.md5($file->path.'|'.$file->size.'|'.$file->version.'|'.$file->updated_at?->timestamp).'"';
    }

    private function xml(int $status, string $body, array $headers = []): Response
    {
        return response('<?xml version="1.0" encoding="utf-8"?>'."\n".$body, $status, $headers + ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    private function text(int $status, string $message): Response
    {
        return response($message, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
