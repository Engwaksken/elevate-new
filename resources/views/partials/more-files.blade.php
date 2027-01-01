{{-- Links to the further files of a record. Expects $record and $url (the address of its first file). --}}
@foreach($record->furtherFiles() as $extra)<span class="more-file"> <a href="{{ $url }}?more={{ $extra->id }}" target="_blank" rel="noopener"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $extra->name }}</a></span>@endforeach
