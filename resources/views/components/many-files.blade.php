{{--
    An upload field for several files; resources/js/file-attach.js lists them, adds to them and takes them out.
    <x-many-files name="attachment" id="leave-doc" accept=".pdf,.jpg" />   sends attachment[]
    Check them with App\Support\ManyFiles.
--}}
@props(['name', 'max' => \App\Support\ManyFiles::MAX])
<input type="file" name="{{ $name }}[]" multiple data-max-files="{{ $max }}" {{ $attributes }}>
