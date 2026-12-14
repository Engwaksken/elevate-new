{{-- Renders a report's sections (see App\Services\Meal\MealReportService). Expects $sections. --}}
@foreach($sections as $section)
    <section class="admin-panel mr-section" id="section-{{ $section['key'] }}">
        <h2 style="font-size:1.05rem;margin:0 0 6px">{{ $section['title'] }}</h2>
        @if(!empty($section['note']))<p class="mr-muted" style="margin:0 0 10px">{{ $section['note'] }}</p>@endif

        @if($section['kind'] === 'cards')
            @if(empty($section['cards']))<p class="mr-muted">No data for this period.</p>@endif
            <div class="admin-stats-grid" style="margin-bottom:0">
                @foreach($section['cards'] as [$label, $value, $hint])
                    <div class="admin-stat"><div><small>{{ $label }}</small><strong>{{ is_numeric($value) ? number_format($value) : $value }}</strong>@if($hint)<span class="admin-stat-hint">{{ $hint }}</span>@endif</div></div>
                @endforeach
            </div>
        @elseif($section['kind'] === 'table')
            @if(empty($section['rows']))
                <p class="mr-muted">No data for this period.</p>
            @else
                <div class="admin-table-wrap"><table class="admin-table">
                    <thead><tr>@foreach($section['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
                    <tbody>@foreach($section['rows'] as $row)<tr>@foreach($row as $cell)<td>{{ is_int($cell) ? number_format($cell) : $cell }}</td>@endforeach</tr>@endforeach</tbody>
                </table></div>
            @endif
        @elseif($section['kind'] === 'stories')
            @forelse($section['stories'] as $story)
                <article class="mr-story">
                    <h3>{{ $story['title'] }}</h3>
                    <p class="mr-muted">{{ collect([$story['name'], $story['programme'], $story['location'], $story['date']])->filter()->join(' · ') }}</p>
                    @if($story['summary'])<p><strong>{{ $story['summary'] }}</strong></p>@endif
                    @if($story['before'])<p><b>Before:</b> {{ $story['before'] }}</p>@endif
                    @if($story['support'])<p><b>Support received:</b> {{ $story['support'] }}</p>@endif
                    <p><b>Change:</b> {{ $story['change'] }}</p>
                    @if($story['quote'])<blockquote>“{{ $story['quote'] }}”</blockquote>@endif
                    <small class="mr-muted">Consent: {{ $story['consent'] }}</small>
                </article>
            @empty
                <p class="mr-muted">No approved stories with consent in this period.</p>
            @endforelse
        @endif
    </section>
@endforeach
