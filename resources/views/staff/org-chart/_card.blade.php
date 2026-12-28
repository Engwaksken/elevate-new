{{-- One person on the organisation chart. Expects $person and $canOpenFiles. --}}
<div class="oc-card {{ $person['executive'] ? 'is-executive' : '' }}" data-oc-card data-oc-search="{{ mb_strtolower(implode(' ', array_filter([$person['name'], $person['title'], $person['department']]))) }}">
    @if($canOpenFiles && $person['employee_id'])
        <a href="{{ route('admin.hr.employees.show', $person['employee_id']) }}" class="oc-name">{{ $person['name'] }}</a>
    @else
        <span class="oc-name">{{ $person['name'] }}</span>
    @endif
    <span class="oc-title">{{ $person['title'] ?? 'Job title not set' }}</span>
    @if($person['department'])<span class="oc-department">{{ $person['department'] }}</span>@endif
    @if(! empty($person['children']))
        <button type="button" class="oc-toggle" data-oc-toggle="{{ $person['id'] }}" aria-expanded="true" aria-label="Show or hide the team of {{ $person['name'] }}"><i class="fas fa-chevron-down" aria-hidden="true"></i> {{ $person['reports'] }}</button>
    @endif
</div>
