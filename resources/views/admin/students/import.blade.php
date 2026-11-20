<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Students', 'Import']" /></x-slot>
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-page-header title="Import students" subtitle="Upload a spreadsheet to create many student accounts at once.">
            <x-slot name="actions">
                <a href="{{ route('admin.students.import.template') }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" /> Download template</a>
            </x-slot>
        </x-page-header>

        <x-flash />

        <form method="POST" action="{{ route('admin.students.import') }}" enctype="multipart/form-data" class="card"
              x-data="{ name: '' }">
            @csrf
            <div class="p-6">
                <label for="file" class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 px-6 py-10 text-center transition hover:border-primary hover:bg-primary/5">
                    <span class="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10 text-primary"><x-icon name="upload" class="h-6 w-6" /></span>
                    <span class="mt-4 text-sm font-semibold text-slate-900" x-text="name || 'Choose an .xlsx or .csv file'">Choose an .xlsx or .csv file</span>
                    <span class="mt-1 text-xs text-slate-500">Columns: name, roll_number, email, phone (optional), department_code (optional)</span>
                    <input id="file" type="file" name="file" accept=".xlsx,.csv" required class="sr-only" @change="name = $event.target.files[0]?.name || ''">
                </label>
            </div>
            <div class="flex items-center justify-end gap-3 rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4">
                <a href="{{ route('admin.students.index') }}" class="btn-secondary">Cancel</a>
                <x-primary-button><x-icon name="upload" class="h-4 w-4" /> Import</x-primary-button>
            </div>
        </form>

        @if ($result)
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="card card-body"><p class="text-sm text-slate-500">Accounts</p><p class="mt-1 text-2xl font-semibold text-success">Created: {{ $result->created }}</p></div>
                <div class="card card-body"><p class="text-sm text-slate-500">Skipped rows</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ count($result->skipped) }}</p></div>
                <div class="card card-body"><p class="text-sm text-slate-500">Emails not sent</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ count($result->emailFailed) }}</p></div>
            </div>

            @if ($result->emailFailed)
                <div class="table-wrap">
                    <div class="alert-warning m-4"><span>Created, but the set-password email could not be sent: {{ count($result->emailFailed) }}</span></div>
                    <table class="data-table">
                        <thead><tr><th>Row</th><th>Email</th></tr></thead>
                        <tbody>
                        @foreach ($result->emailFailed as $f)
                            <tr><td>{{ $f['row'] }}</td><td>{{ $f['email'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($result->skipped)
                <div class="table-wrap">
                    <div class="border-b border-slate-100 px-6 py-4"><h2 class="text-base font-semibold">Skipped rows: {{ count($result->skipped) }}</h2></div>
                    <table class="data-table">
                        <thead><tr><th>Row</th><th>Reason</th></tr></thead>
                        <tbody>
                        @foreach ($result->skipped as $s)
                            <tr><td class="font-mono text-xs">{{ $s['row'] }}</td><td class="text-danger">{{ $s['reason'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
</x-app-layout>
