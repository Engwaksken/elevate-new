<?php

namespace App\Support;

use App\Models\RecordFile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** An upload field that takes one file (the mobile app) or several (the website). */
final class ManyFiles
{
    public const MAX = 10;

    /** Checks every file and reports under the field's own name, saying which file is wrong. */
    public static function rule(array $each, int $max = self::MAX): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($each, $max) {
            $files = Arr::wrap($value);
            // Until the migration has run there is nowhere to keep a second file.
            $max = RecordFile::ready() ? $max : 1;
            if (count($files) > $max) {
                $fail($max === 1 ? 'Attach one file only for now.' : "Attach at most {$max} files at a time.");

                return;
            }
            foreach ($files as $file) {
                $name = $file instanceof UploadedFile ? '"'.$file->getClientOriginalName().'"' : 'file';
                $check = Validator::make(['file' => $file], ['file' => ['required', 'file', ...$each]], [], ['file' => $name]);
                if ($check->fails()) {
                    $fail($check->errors()->first());
                }
            }
        };
    }

    /** @return array<int, UploadedFile> */
    public static function from(Request $request, string $field): array
    {
        return array_values(array_filter(Arr::wrap($request->file($field)), fn ($f) => $f instanceof UploadedFile));
    }
}
