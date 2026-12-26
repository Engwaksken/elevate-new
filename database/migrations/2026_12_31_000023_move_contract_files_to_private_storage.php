<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Employment contracts used to be stored on the public disk, where anyone with the
 * link could open them. Move the files to private storage; the paths stay the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        foreach (DB::table('employment_contracts')->whereNotNull('document_path')->pluck('document_path') as $path) {
            if (! str_starts_with($path, 'contracts/') || ! $public->exists($path)) {
                continue;
            }
            // Remove the public copy only once the private one is complete.
            if (! $private->exists($path)) {
                $private->writeStream($path, $public->readStream($path));
            }
            if ($private->exists($path) && $private->size($path) === $public->size($path)) {
                $public->delete($path);
            }
        }
    }

    public function down(): void
    {
        // Not reversed: contracts must not become public again.
    }
};
