@php($selectedPermissions = ($locked ?? false) ? array_values(array_diff($selectedPermissions, ['system.full_read_only'])) : $selectedPermissions)
<div class="permission-grid" data-permission-selection>
    @foreach($permissionGroups as $group)
        <section class="permission-group">
            <h4>{{ $group['label'] }}</h4>
            @if(isset($group['permissions']['system.full_access']) || isset($group['permissions']['system.full_read_only']))
            <p class="muted">Pełny dostęp operacyjny i pełny dostęp tylko do odczytu wykluczają się. Możesz także pozostawić oba wyłączone.</p>
            <p data-access-mode-status role="status" class="muted" hidden></p>
            @endif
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
