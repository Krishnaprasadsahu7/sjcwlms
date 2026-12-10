<?php

use App\Models\Setting;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Database\Migrations\Migration;

/**
 * The college name saved with the draft moved from its own setting (appearance_draft_college_name)
 * into the appearance data (identity.college_name). Carry a pending value over, then drop the setting.
 */
return new class extends Migration
{
    public function up(): void
    {
        $old = Setting::find('appearance_draft_college_name');
        if (! $old) {
            return;
        }

        if (is_string($old->value) && trim($old->value) !== '') {
            $draft = app(AppearanceStore::class)->draft();
            $draft['identity']['college_name'] = trim($old->value);
            Setting::updateOrCreate(['key' => 'appearance_draft'], ['value' => AppearanceDefaults::normalise($draft)]);
        }
        $old->delete();
        app()->forgetInstance(SettingsStore::class);
    }

    public function down(): void
    {
        // Nothing to undo: the name stays in the draft.
    }
};
