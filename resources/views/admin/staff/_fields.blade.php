@php($u = $user ?? null)
@php($isSuper = auth()->user()->isSuperAdmin())
<div class="grid gap-6 sm:grid-cols-2">
    <div>
        <label class="form-label" for="name">Name</label>
        <input id="name" name="name" value="{{ old('name', $u?->name) }}" required maxlength="120" class="form-input">
    </div>
    <div>
        <label class="form-label" for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $u?->email) }}" required maxlength="255" class="form-input">
    </div>
    <div>
        <label class="form-label" for="role">Role</label>
        <select id="role" name="role" class="form-input">
            @foreach ($isSuper ? [\App\Enums\Role::DeptAdmin, \App\Enums\Role::Faculty, \App\Enums\Role::SuperAdmin] : [\App\Enums\Role::Faculty] as $r)
                <option value="{{ $r->value }}" @selected(old('role', $u?->role?->value) === $r->value)>{{ $r->label() }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label" for="department_id">Department</label>
        <select id="department_id" name="department_id" class="form-input">
            @if ($isSuper)<option value="">None</option>@endif
            @foreach ($departments as $d)
                <option value="{{ $d->id }}" @selected((int) old('department_id', $u?->department_id) === $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        <p class="form-hint">Not used for super admins.</p>
    </div>
</div>
