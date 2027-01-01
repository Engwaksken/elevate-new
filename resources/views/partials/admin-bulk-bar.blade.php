{{-- Bulk delete bar. Expects $bulkRoute and $bulkTableId; $bulkConfirm replaces the question ({count} = how many). --}}
<div class="admin-bulk-bar" id="{{ $bulkTableId }}-bar">
    <strong><span data-selected-count>0</span> selected</strong>
    <form method="POST" action="{{ $bulkRoute }}" data-bulk-form data-table="{{ $bulkTableId }}" @isset($bulkConfirm) data-bulk-confirm="{{ $bulkConfirm }}" @endisset>
        @csrf @method('DELETE')
        <button class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Delete Selected</button>
    </form>
</div>
