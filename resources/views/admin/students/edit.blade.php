<x-app-layout>
    <x-slot name="header"><x-breadcrumb :items="['Manage', 'Students', $user->name]" /></x-slot>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex items-center gap-4">
            <x-avatar :name="$user->name" size="h-12 w-12 text-sm" />
            <x-page-header :title="'Edit '.$user->name" :subtitle="$user->email" />
        </div>
        <div class="mt-6">
            <x-form-card :action="route('admin.students.update', $user)" method="PUT" submit="Save changes" :cancel="route('admin.students.index')">
                <div class="grid gap-6 sm:grid-cols-2">
                    @foreach ([['name', 'Name', 'text'], ['roll_number', 'Roll number', 'text'], ['email', 'Email', 'email'], ['phone', 'Phone', 'text']] as [$f, $label, $type])
                        <div>
                            <label class="form-label" for="{{ $f }}">{{ $label }}</label>
                            <input id="{{ $f }}" type="{{ $type }}" name="{{ $f }}" value="{{ old($f, $user->$f) }}" @required($f !== 'phone') class="form-input">
                        </div>
                    @endforeach
                    <div>
                        <label class="form-label" for="department_id">Home department</label>
                        <select id="department_id" name="department_id" class="form-input">
                            <option value="">None</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected((int) old('department_id', $user->department_id) === $d->id)>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($user->status !== \App\Enums\UserStatus::Pending)
                        <div>
                            <label class="form-label" for="status">Status</label>
                            <select id="status" name="status" class="form-input">
                                @foreach (['active', 'disabled'] as $st)
                                    <option value="{{ $st }}" @selected(old('status', $user->status->value) === $st)>{{ ucfirst($st) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
            </x-form-card>
        </div>
    </div>
</x-app-layout>
