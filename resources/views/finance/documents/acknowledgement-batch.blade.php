{{-- Several acknowledgement forms in one PDF, one per page. --}}
@foreach($forms as $ack)
    @php
        $html = view('finance.documents.acknowledgement', ['ack' => $ack])->render();
        if (! $loop->first) { $html = preg_replace('/^.*?<body>/s', '', $html); }
        if (! $loop->last) { $html = preg_replace('/<\/body>.*$/s', '', $html); }
    @endphp
    {!! $html !!}
    @unless($loop->last)<div style="page-break-after:always"></div>@endunless
@endforeach
