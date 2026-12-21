<section class="card card-body space-y-3">
    <button type="submit" form="appearance-form" class="btn-primary w-full justify-center">Save draft</button>
    <button type="button" class="btn-secondary w-full justify-center" @click="tab = 'preview'; $nextTick(() => document.getElementById('tab-preview').scrollIntoView({ block: 'nearest' }))"><x-icon name="eye" class="h-4 w-4" /> Preview</button>
    <button type="button" class="btn-orange w-full justify-center" @click="$dispatch('open-modal', 'publish-appearance')">Publish</button>
    <p x-show="dirty" class="text-xs text-amber-700" style="display: none">You have unsaved edits.</p>
    <form method="POST" action="{{ route('admin.appearance.reset') }}" onsubmit="return confirm('Put the draft back to the default look? Your draft edits are replaced. Nothing changes for others until you publish.')">
        @csrf
        <button type="submit" class="btn-soft-danger w-full justify-center">Reset to default</button>
    </form>
</section>
