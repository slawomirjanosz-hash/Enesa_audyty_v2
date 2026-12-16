<div class="permission-grid">
    @foreach($permissionGroups as $group)
        <section class="permission-group">
            <h4>{{ $group['label'] }}</h4>
            @if(!empty($group['description']))<p style="font-size:13px;color:#64748b">{{ $group['description'] }}</p>@endif
            @foreach($group['permissions'] as $permission => $label)
                <label class="permission">
                    <input type="checkbox" name="permissions[]" value="{{ $permission }}" {{ in_array($permission, $selectedPermissions, true) ? 'checked' : '' }} {{ ($locked ?? false) && $permission !== 'hr.vehicles.responsible' ? 'disabled' : '' }}>
                    <span>{{ $label }}</span>
                </label>
                @if(($locked ?? false) && $permission !== 'hr.vehicles.responsible' && in_array($permission, $selectedPermissions, true))
                    <input type="hidden" name="permissions[]" value="{{ $permission }}">
                @endif
            @endforeach
        </section>
    @endforeach
</div>
