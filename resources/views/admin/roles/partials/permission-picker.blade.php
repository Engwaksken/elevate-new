{{--
    Permission picker for the role modals: search, collapsible module cards,
    expand / collapse all, select all / clear, and a selected count per module.
    @param string $pickerId  unique element id
    @param \Illuminate\Support\Collection $permissions  grouped by module
    @param array<int> $selected  permission ids already on the role
--}}
@php($selected = array_map('intval', $selected ?? []))
<div class="rp-picker" id="{{ $pickerId }}" data-rp-picker>
    <div class="rp-toolbar">
        <div class="search-box rp-search">
            <i class="fas fa-magnifying-glass"></i>
            <input type="search" data-rp-search placeholder="Search permissions or modules..." aria-label="Search permissions">
        </div>
        <span class="rp-total" data-rp-total aria-live="polite"></span>
        <div class="rp-buttons">
            <button type="button" class="btn btn-outline btn-sm" data-rp-expand><i class="fas fa-angles-down"></i> Expand all</button>
            <button type="button" class="btn btn-outline btn-sm" data-rp-collapse><i class="fas fa-angles-up"></i> Collapse all</button>
            <button type="button" class="btn btn-outline btn-sm" data-rp-select-all>Select all</button>
            <button type="button" class="btn btn-outline btn-sm" data-rp-clear>Clear all</button>
        </div>
    </div>
    <div class="rp-modules">
        @foreach($permissions as $module => $items)
            @php($moduleLabel = ucfirst(str_replace('_', ' ', $module ?: 'General')))
            @php($bodyId = $pickerId.'-m-'.\Illuminate\Support\Str::slug($module ?: 'general'))
            <section class="rp-module" data-rp-module data-rp-name="{{ strtolower($moduleLabel) }}">
                <div class="rp-module-head">
                    <button type="button" class="rp-module-toggle" data-rp-toggle aria-expanded="false" aria-controls="{{ $bodyId }}">
                        <i class="fas fa-chevron-right rp-chevron"></i>
                        <strong>{{ $moduleLabel }}</strong>
                        <span class="rp-count" data-rp-count></span>
                    </button>
                    <label class="rp-module-all"><input type="checkbox" data-rp-module-all aria-label="Select every {{ $moduleLabel }} permission"> All</label>
                </div>
                <div class="rp-module-body" id="{{ $bodyId }}" hidden>
                    @foreach($items as $permission)
                        <label class="permission-check rp-item" data-rp-item data-rp-text="{{ strtolower($permission->name.' '.$permission->slug.' '.$moduleLabel) }}" title="{{ $permission->slug }}">
                            <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(in_array((int) $permission->id, $selected, true))>
                            <span>{{ $permission->name }}<small>{{ $permission->slug }}</small></span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="rp-empty" data-rp-empty hidden>No permissions match your search.</p>
    </div>
</div>
