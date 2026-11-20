@php($u = $user ?? null)
@php($isSuper = auth()->user()->isSuperAdmin())
@if ($errors->any())
    <div class="mb-4 text-red-600 text-sm"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<div class="mb-4">
    <label class="block text-sm font-medium" for="name">Name</label>
    <input id="name" name="name" value="{{ old('name', $u?->name) }}" required maxlength="120" class="mt-1 w-full border-gray-300 rounded">
</div>
<div class="mb-4">
    <label class="block text-sm font-medium" for="email">Email</label>
    <input id="email" type="email" name="email" value="{{ old('email', $u?->email) }}" required maxlength="255" class="mt-1 w-full border-gray-300 rounded">
</div>
<div class="mb-4">
    <label class="block text-sm font-medium" for="role">Role</label>
    <select id="role" name="role" class="mt-1 w-full border-gray-300 rounded">
        @foreach ($isSuper ? [\App\Enums\Role::DeptAdmin, \App\Enums\Role::Faculty, \App\Enums\Role::SuperAdmin] : [\App\Enums\Role::Faculty] as $r)
            <option value="{{ $r->value }}" @selected(old('role', $u?->role?->value) === $r->value)>{{ $r->label() }}</option>
        @endforeach
    </select>
</div>
<div class="mb-4">
    <label class="block text-sm font-medium" for="department_id">Department (not used for super admins)</label>
    <select id="department_id" name="department_id" class="mt-1 w-full border-gray-300 rounded">
        @if ($isSuper)<option value="">None</option>@endif
        @foreach ($departments as $d)
            <option value="{{ $d->id }}" @selected((int) old('department_id', $u?->department_id) === $d->id)>{{ $d->name }}</option>
        @endforeach
    </select>
</div>
