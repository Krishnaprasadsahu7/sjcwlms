<section class="card card-body space-y-3">
    <button type="submit" form="appearance-form" class="btn-primary w-full justify-center">Save draft</button>
    @if (Route::has('admin.appearance.preview'))
        <a href="{{ route('admin.appearance.preview') }}" target="_blank" rel="noopener" class="btn-secondary w-full justify-center"><x-icon name="eye" class="h-4 w-4" /> Preview</a>
    @endif
    <button type="button" class="btn-orange w-full justify-center" @click="$dispatch('open-modal', 'publish-appearance')">Publish</button>
    <p x-show="dirty" class="text-xs text-amber-700" style="display: none">You have unsaved edits.</p>
    <form method="POST" action="{{ route('admin.appearance.reset') }}" onsubmit="return confirm('Put the draft back to the default look? Your draft edits are replaced. Nothing changes for others until you publish.')">
        @csrf
        <button type="submit" class="btn-soft-danger w-full justify-center">Reset to default</button>
    </form>
</section>
