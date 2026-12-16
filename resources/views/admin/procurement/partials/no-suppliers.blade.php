{{-- Shown in the quotation windows when no supplier can quote. Expects $supplierTotal. --}}
<p><strong>No supplier is pre-qualified yet.</strong> {{ $supplierTotal ? 'You have '.$supplierTotal.' supplier(s) on file, but none is approved with an unexpired pre-qualification.' : 'There are no suppliers on file.' }}</p>
<p>Open Suppliers, {{ $supplierTotal ? 'choose Pre-qualify next to each one that may quote' : 'add your suppliers and pre-qualify them' }}, then come back here.</p>
<p><a class="btn btn-primary btn-sm" href="{{ route('admin.procurement.suppliers.index') }}">Open suppliers</a></p>
