<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/** A record shown in a dialog over its list (resources/views/partials/record-modal-host.blade.php). */
trait OpensRecordDialogs
{
    /** The list page asks for the dialog alone; anyone else gets the list with the dialog open. */
    protected function wantsDialogOnly(Request $request): bool
    {
        return $request->ajax() && $request->boolean('modal');
    }
}
