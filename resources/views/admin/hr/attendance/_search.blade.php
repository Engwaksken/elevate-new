{{-- Staff search inside a filter form. --}}
<div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" maxlength="100" placeholder="Search name or staff number..." aria-label="Search staff"></div>
