@php($field = "guides.$audience.$index")
<div class="login-guide-row" data-guide-row>
    <div>
        <label for="guide-{{ $audience }}-{{ $index }}-title">Guide name</label>
        <input id="guide-{{ $audience }}-{{ $index }}-title" name="guides[{{ $audience }}][{{ $index }}][title]" value="{{ $row['title'] ?? '' }}" maxlength="120" placeholder="e.g. How to sign in">
        @error($field.'.title')<small class="login-guide-error">{{ $message }}</small>@enderror
    </div>
    <div>
        <label for="guide-{{ $audience }}-{{ $index }}-url">Link</label>
        <input id="guide-{{ $audience }}-{{ $index }}-url" name="guides[{{ $audience }}][{{ $index }}][url]" value="{{ $row['url'] ?? '' }}" maxlength="2000" inputmode="url" placeholder="https://...">
        @error($field.'.url')<small class="login-guide-error">{{ $message }}</small>@enderror
    </div>
    <button type="button" class="btn btn-outline" data-guide-remove aria-label="Remove this guide"><i class="fas fa-trash"></i> Remove</button>
</div>
