@php $label = $check->statusLabel(); @endphp
<span class="status-chip" style="{{ ['Approved' => 'background:#dcfae6;color:#05603a', 'Awaiting approval' => 'background:#fef0c7;color:#93370d'][$label] ?? 'background:#d1e9ff;color:#1849a9' }}">{{ $label }}</span>
