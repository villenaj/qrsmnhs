<table class="table table-bordered table-striped">
  <tr>
    <th width="33%">Name</th>
    <th width="33%">Status</th>
    <th width="33%">Time</th>
  </tr>
  @foreach ($entries as $entry)
    <tr>
      <td>{{ $entry['name'] }}</td>
      <td>{{ $entry['status'] }}</td>
      <td>{{ $entry['time'] }}</td>
    </tr>
  @endforeach
</table>
