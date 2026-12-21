<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The college name saved with the draft moved from its own setting (appearance_draft_college_name)
 * into the appearance data (identity.college_name). Carry a pending value over, then drop the setting.
 *
 * Plain queries only (no models or app services), so the migration keeps working however those
 * change later. Idempotent: once the old setting is gone it does nothing. A draft that does not
 * exist yet starts from the live version's data, as the store does; missing keys are filled with
 * the defaults whenever the draft is read.
 */
return new class extends Migration
{
    public function up(): void
    {
        $old = DB::table('settings')->where('key', 'appearance_draft_college_name')->first();
        if (! $old) {
            return;
        }

        $name = json_decode((string) $old->value, true);
        if (is_string($name) && trim($name) !== '') {
            DB::transaction(function () use ($name) {
                $draft = $this->decode(DB::table('settings')->where('key', 'appearance_draft')->value('value'));
                if ($draft === null && Schema::hasTable('appearance_versions')) {
                    $draft = $this->decode(DB::table('appearance_versions')->orderByDesc('id')->value('data'));
                }
                $draft ??= [];
                if (! isset($draft['identity']) || ! is_array($draft['identity'])) {
                    $draft['identity'] = [];
                }
                $draft['identity']['college_name'] = mb_substr(trim($name), 0, 150);

                $value = json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $now = now();
                if (DB::table('settings')->where('key', 'appearance_draft')->exists()) {
                    DB::table('settings')->where('key', 'appearance_draft')->update(['value' => $value, 'updated_at' => $now]);
                } else {
                    DB::table('settings')->insert(['key' => 'appearance_draft', 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
                }
            });
        }

        DB::table('settings')->where('key', 'appearance_draft_college_name')->delete();
    }

    public function down(): void
    {
        // Nothing to undo: the name stays in the draft.
    }

    /** A JSON column value as an array, or null when absent or not an object. */
    private function decode(mixed $json): ?array
    {
        $data = is_string($json) ? json_decode($json, true) : null;

        return is_array($data) ? $data : null;
    }
};
