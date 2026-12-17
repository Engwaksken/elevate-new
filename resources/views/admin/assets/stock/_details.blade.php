{{-- Who, what for and how much, for one movement. Needs $m. --}}
{{ collect([$m->issuedTo ? ($m->type === 'returned' ? 'By ' : 'To ').$m->issuedTo->name : null, $m->supplier ? 'From '.$m->supplier->name : null, $m->unit_cost !== null ? 'UGX '.number_format((float) $m->unit_cost).' each' : null, $m->reference, $m->note])->filter()->join(' · ') ?: '-' }}
