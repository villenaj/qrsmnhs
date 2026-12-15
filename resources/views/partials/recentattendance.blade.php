@if (empty($entries))
  <div class="empty-state"><i class="fas fa-qrcode"></i>No scans yet today.</div>
@else
  <table class="table table-striped table-sm mb-0">
    <thead>
      <tr><th class="ps-3">Name</th><th>Status</th><th class="pe-3 text-end">Time</th></tr>
    </thead>
    <tbody>
      @foreach ($entries as $entry)
        <tr>
          <td class="ps-3">{{ $entry['name'] }}</td>
          <td>
            <span class="badge {{ $entry['status'] === 'Arrived' ? 'bg-success' : 'bg-secondary' }}">{{ $entry['status'] }}</span>
          </td>
          <td class="pe-3 text-end time-cell">{{ $entry['time'] }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
@endif
