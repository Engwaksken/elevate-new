<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Participant IDs used the programme/project's record number as their first
 * part, e.g. EH-2026-001/GUL/C4/26/043. Keep only the short code:
 * EH/GUL/C4/26/043. Each person keeps their number unless it is already
 * taken under the shorter prefix; the old ID is kept as an alias so it still
 * finds them (e.g. in bulk enrolment uploads).
 */
return new class extends Migration
{
    private function shorten(string $segment): string
    {
        return preg_replace('/^(.+?)-\d{4}-\d+$/', '$1', $segment) ?: $segment;
    }

    public function up(): void
    {
        if (! Schema::hasTable('enrolments') || ! Schema::hasColumn('enrolments', 'enrolment_code')) return;

        DB::transaction(function () {
            $rows = DB::table('enrolments')->whereNotNull('enrolment_code')->orderBy('id')->get(['id', 'user_id', 'course_id', 'enrolment_code']);
            $sequences = Schema::hasTable('enrolment_identity_sequences')
                ? DB::table('enrolment_identity_sequences')->pluck('last_number', 'prefix')->all() : [];
            $hasAliases = Schema::hasTable('participant_id_aliases');

            // Every ID already in use, and by whom, so nothing is handed out twice.
            $taken = [];
            foreach ($rows as $row) $taken[$row->enrolment_code] = $row->user_id;
            foreach (DB::table('users')->whereNotNull('participant_code')->get(['id', 'participant_code']) as $user) $taken[$user->participant_code] ??= $user->id;
            if ($hasAliases) foreach (DB::table('participant_id_aliases')->get(['user_id', 'alias']) as $alias) $taken[$alias->alias] ??= $alias->user_id;

            $changes = [];
            $counters = [];
            foreach ($rows as $row) {
                $parts = explode('/', $row->enrolment_code);
                if (count($parts) !== 5 || ! ctype_digit($parts[4])) continue;
                $short = $this->shorten($parts[0]);
                if ($short === $parts[0]) continue;

                $oldPrefix = implode('/', array_slice($parts, 0, 4));
                $parts[0] = $short;
                $newPrefix = implode('/', array_slice($parts, 0, 4));
                $counters[$newPrefix] = max($counters[$newPrefix] ?? 0, $sequences[$newPrefix] ?? 0, $sequences[$oldPrefix] ?? 0, (int) $parts[4]);
                $changes[$row->id] = ['row' => $row, 'prefix' => $newPrefix, 'number' => $parts[4]];
            }
            if ($changes === []) return;

            // Counters must also clear any numbers already used under the new prefix.
            foreach ($taken as $code => $_) {
                $parts = explode('/', (string) $code);
                if (count($parts) === 5 && ctype_digit($parts[4]) && isset($counters[$prefix = implode('/', array_slice($parts, 0, 4))])) {
                    $counters[$prefix] = max($counters[$prefix], (int) $parts[4]);
                }
            }

            $mapping = [];
            foreach ($changes as $id => $change) {
                $row = $change['row'];
                $candidate = $change['prefix'].'/'.str_pad($change['number'], 3, '0', STR_PAD_LEFT);
                while (isset($taken[$candidate]) && (int) $taken[$candidate] !== (int) $row->user_id) {
                    $candidate = $change['prefix'].'/'.str_pad((string) ++$counters[$change['prefix']], 3, '0', STR_PAD_LEFT);
                }
                $taken[$candidate] = $row->user_id;
                $changes[$id]['new'] = $candidate;
                $mapping[$row->enrolment_code] = $candidate;
            }

            // Two passes so the unique index never sees a duplicate mid-way.
            foreach ($changes as $id => $change) {
                DB::table('enrolments')->where('id', $id)->update(['enrolment_code' => 'PRG-ID-MIGRATION-'.$id]);
            }
            foreach ($changes as $id => $change) {
                $row = $change['row'];
                DB::table('enrolments')->where('id', $id)->update(['enrolment_code' => $change['new']]);
                if ($hasAliases) {
                    DB::table('participant_id_aliases')->insertOrIgnore(['user_id' => $row->user_id, 'alias' => $row->enrolment_code]);
                }
                // Issued course certificates are drawn again with the new ID next time they're opened.
                if (Schema::hasTable('certificates') && Schema::hasColumn('certificates', 'pdf_path')) {
                    // Only server-drawn files (certificates/{number}.pdf); imported ones are kept.
                    DB::table('certificates')->where('user_id', $row->user_id)->where('course_id', $row->course_id)
                        ->whereNotNull('pdf_path')->get(['id', 'certificate_number', 'pdf_path'])
                        ->filter(fn ($c) => $c->pdf_path === 'certificates/'.$c->certificate_number.'.pdf')
                        ->each(fn ($c) => DB::table('certificates')->where('id', $c->id)->update(['pdf_path' => null]));
                }
            }

            $users = DB::table('users')->whereIn('participant_code', array_keys($mapping))->get(['id', 'participant_code']);
            foreach ($users as $user) DB::table('users')->where('id', $user->id)->update(['participant_code' => 'PRG-PID-MIGRATION-'.$user->id]);
            foreach ($users as $user) DB::table('users')->where('id', $user->id)->update(['participant_code' => $mapping[$user->participant_code]]);

            if (Schema::hasTable('enrolment_identity_sequences')) {
                foreach ($counters as $prefix => $last) {
                    DB::table('enrolment_identity_sequences')->updateOrInsert(['prefix' => $prefix], ['last_number' => $last]);
                }
            }
        });
    }

    public function down(): void
    {
        // Participant IDs stay as they are; the old ones remain as aliases.
    }
};
