<?php

use App\Models\Enrolment;
use App\Services\EnrolmentIdentityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Participant IDs go back to Programme/Branch/Cohort/Year/Number
 * (EH/GUL/C1/26/043) instead of using the course number in the third part.
 * People keep their number where it is free under the new prefix; otherwise
 * they get the next free one. Old IDs are kept as aliases, generated course
 * certificate PDFs are redrawn, and every enrolment keeps a unique ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('enrolments') || ! Schema::hasColumn('enrolments', 'enrolment_code')) return;

        $identity = app(EnrolmentIdentityService::class);

        DB::transaction(function () use ($identity) {
            $rows = Enrolment::query()->whereNotNull('enrolment_code')->orderBy('id')->get();
            $sequences = DB::table('enrolment_identity_sequences')->pluck('last_number', 'prefix')->all();
            $hasAliases = Schema::hasTable('participant_id_aliases');

            // Codes held by enrolments (must stay unique) and by people (participant IDs, aliases).
            $held = [];
            foreach ($rows as $row) $held[$row->enrolment_code] = $row->id;
            $owner = [];
            foreach ($rows as $row) $owner[$row->enrolment_code] = $row->user_id;
            foreach (DB::table('users')->whereNotNull('participant_code')->get(['id', 'participant_code']) as $user) $owner[$user->participant_code] ??= $user->id;
            if ($hasAliases) foreach (DB::table('participant_id_aliases')->get(['user_id', 'alias']) as $alias) $owner[$alias->alias] ??= $alias->user_id;

            $counters = [];
            $counter = function (string $prefix) use (&$counters, $sequences, $owner): int {
                if (! isset($counters[$prefix])) {
                    $max = (int) ($sequences[$prefix] ?? 0);
                    foreach (array_keys($owner) as $code) {
                        if (str_starts_with((string) $code, $prefix.'/') && ctype_digit($n = substr((string) $code, strlen($prefix) + 1))) {
                            $max = max($max, (int) $n);
                        }
                    }
                    $counters[$prefix] = $max;
                }

                return $counters[$prefix];
            };

            $changes = [];
            foreach ($rows as $row) {
                $parts = explode('/', (string) $row->enrolment_code);
                if (count($parts) !== 5 || ! ctype_digit($parts[4])) continue;
                $oldPrefix = implode('/', array_slice($parts, 0, 4));
                // Keep the year the ID was issued with.
                $newParts = explode('/', $identity->prefixFor($row));
                $newParts[3] = $parts[3];
                $newPrefix = implode('/', $newParts);
                if ($newPrefix === $oldPrefix) continue;

                $free = fn (string $code) => (! isset($held[$code]) || $held[$code] === $row->id)
                    && (! isset($owner[$code]) || (int) $owner[$code] === (int) $row->user_id);
                $candidate = $newPrefix.'/'.str_pad($parts[4], 3, '0', STR_PAD_LEFT);
                if (! $free($candidate)) {
                    $next = $counter($newPrefix);
                    do {
                        $candidate = $newPrefix.'/'.str_pad((string) ++$next, 3, '0', STR_PAD_LEFT);
                    } while (! $free($candidate));
                    $counters[$newPrefix] = $next;
                }
                $counters[$newPrefix] = max($counter($newPrefix), (int) substr($candidate, strrpos($candidate, '/') + 1));

                unset($held[$row->enrolment_code]);
                $held[$candidate] = $row->id;
                $owner[$candidate] = $row->user_id;
                $changes[$row->id] = ['row' => $row, 'new' => $candidate];
            }
            if ($changes === []) return;

            // Two passes so the unique index never sees a duplicate mid-way.
            foreach ($changes as $id => $change) {
                DB::table('enrolments')->where('id', $id)->update(['enrolment_code' => 'COHORT-ID-MIGRATION-'.$id]);
            }
            $mapping = [];
            foreach ($changes as $id => $change) {
                $row = $change['row'];
                DB::table('enrolments')->where('id', $id)->update(['enrolment_code' => $change['new']]);
                $mapping[$row->enrolment_code] = $change['new'];
                if ($hasAliases) {
                    DB::table('participant_id_aliases')->insertOrIgnore(['user_id' => $row->user_id, 'alias' => $row->enrolment_code]);
                }
                if (Schema::hasTable('certificates')) {
                    DB::table('certificates')->where('user_id', $row->user_id)->where('course_id', $row->course_id)
                        ->whereNotNull('pdf_path')->get(['id', 'certificate_number', 'pdf_path'])
                        ->filter(fn ($c) => $c->pdf_path === 'certificates/'.$c->certificate_number.'.pdf')
                        ->each(fn ($c) => DB::table('certificates')->where('id', $c->id)->update(['pdf_path' => null]));
                }
            }

            $users = DB::table('users')->whereIn('participant_code', array_keys($mapping))->get(['id', 'participant_code']);
            foreach ($users as $user) DB::table('users')->where('id', $user->id)->update(['participant_code' => 'COHORT-PID-MIGRATION-'.$user->id]);
            foreach ($users as $user) DB::table('users')->where('id', $user->id)->update(['participant_code' => $mapping[$user->participant_code]]);

            foreach ($counters as $prefix => $last) {
                DB::table('enrolment_identity_sequences')->updateOrInsert(['prefix' => $prefix], ['last_number' => $last]);
            }
        });
    }

    public function down(): void
    {
        // Participant IDs stay as they are; the old ones remain as aliases.
    }
};
