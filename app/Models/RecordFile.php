<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A further file of a record (App\Models\Concerns\HasMoreFiles). Whoever may open the record's first file may open these. */
class RecordFile extends Model
{
    public const DISK = 'local';

    private static bool $ready = false;

    protected $fillable = ['path', 'name'];

    /** False between deploying the code and running the migration. */
    public static function ready(): bool
    {
        return self::$ready = self::$ready || Schema::hasTable('record_files');
    }

    public function send(): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($this->path), 404);
        $inline = in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true);

        return $disk->response($this->path, Str::ascii($this->name), ['X-Content-Type-Options' => 'nosniff'], $inline ? 'inline' : 'attachment');
    }
}
