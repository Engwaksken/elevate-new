<?php

namespace App\Models\Concerns;

use App\Models\RecordFile;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** A record whose first file is in its own columns and whose further files are in record_files. */
trait HasMoreFiles
{
    protected static function bootHasMoreFiles(): void
    {
        static::deleted(fn ($record) => $record->dropMoreFiles());
    }

    public function moreFiles(): MorphMany
    {
        return $this->morphMany(RecordFile::class, 'record')->orderBy('id');
    }

    /** @return Collection<int, RecordFile> */
    public function furtherFiles(): Collection
    {
        return RecordFile::ready() ? $this->moreFiles()->get() : collect();
    }

    /** The further file asked for with ?more=ID, or null when the first one is wanted. */
    public function furtherFile(mixed $id): ?RecordFile
    {
        return filled($id) ? $this->moreFiles()->findOrFail((int) $id) : null;
    }

    /**
     * Put these in place of the further files the record had.
     *
     * @param  array<int, UploadedFile>  $files  without the first one
     */
    public function keepMoreFiles(array $files, string $folder): void
    {
        $this->dropMoreFiles();
        foreach ($files as $file) {
            $this->moreFiles()->create(['path' => $file->store($folder, RecordFile::DISK), 'name' => mb_substr($file->getClientOriginalName(), -200)]);
        }
    }

    public function dropMoreFiles(): void
    {
        if (! RecordFile::ready()) {
            return;
        }
        $paths = $this->moreFiles()->pluck('path')->all();
        if ($paths) {
            $this->moreFiles()->delete();
            DB::afterCommit(fn () => Storage::disk(RecordFile::DISK)->delete($paths));
        }
    }
}
