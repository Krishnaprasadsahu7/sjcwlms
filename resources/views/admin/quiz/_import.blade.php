{{-- Spreadsheet upload for a quiz's question list. $action: where the file is posted. --}}
@php($importErrors = session('import_errors', []))
<div class="card">
    <div class="card-head">
        <h2 class="font-display text-base font-semibold text-ink">Upload questions</h2>
        <a href="{{ route('admin.questions.import.template') }}" class="btn-secondary btn-sm"><x-icon name="download" class="h-4 w-4" /> Download template</a>
    </div>
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 p-6">
        @csrf
        <div class="min-w-0 flex-1">
            <label class="form-label" for="import_file">Filled template (.xlsx or .csv, up to 500 questions)</label>
            <input id="import_file" type="file" name="file" accept=".xlsx,.csv" required class="form-input">
        </div>
        <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Upload</button>
    </form>
    @if ($importErrors)
        <div class="border-t border-slate-100">
            <div class="alert-danger m-4" role="alert"><span>Nothing was added. Fix these rows and upload the file again.</span></div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Row</th><th>Problem</th></tr></thead>
                    <tbody>
                        @foreach ($importErrors as $error)
                            <tr><td class="font-mono text-xs">{{ $error['row'] }}</td><td class="text-danger">{{ $error['message'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
