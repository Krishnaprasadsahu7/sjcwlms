{{-- Appended to every preview page: links and forms do nothing inside the preview frame. --}}
<script @if (! empty($cspNonce)) nonce="{{ $cspNonce }}" @endif>
    document.addEventListener('click', (e) => { if (e.target.closest('a[href]')) e.preventDefault(); }, true);
    document.addEventListener('submit', (e) => e.preventDefault(), true);
</script>
