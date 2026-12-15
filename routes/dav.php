<?php

use App\Http\Controllers\Staff\DocumentDavController;
use Illuminate\Support\Facades\Route;

/*
| "Open in desktop app" (WebDAV). Registered in bootstrap/app.php without the web
| middleware: Word, Excel and PowerPoint send no cookies or CSRF token, so the
| private, expiring token in the path is the credential (see DesktopEditing).
*/
$methods = ['GET', 'HEAD', 'PUT', 'OPTIONS', 'PROPFIND', 'PROPPATCH', 'LOCK', 'UNLOCK', 'DELETE', 'MOVE', 'COPY', 'MKCOL'];

Route::prefix('dav/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->middleware('throttle:600,1')->group(function () use ($methods) {
    Route::match($methods, '/', [DocumentDavController::class, 'handle'])->name('dav.folder');
    Route::match($methods, '/{name}', [DocumentDavController::class, 'handle'])->where('name', '[^/]+')->name('dav.file');
});
