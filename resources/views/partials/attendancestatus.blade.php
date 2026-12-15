<table class="table table-bordered table-striped">
  <tr>
    <th width="80%">Name</th>
    <th width="10%">AM</th>
    <th width="10%">PM</th>
  </tr>
  @foreach ($rows as $row)
    <tr>
      <td>{{ $row->firstname }} {{ $row->lastname }}</td>
      <td>@if ($row->amin)<i class="fas fa-circle text-success"></i>@endif</td>
      <td>@if ($row->pmin)<i class="fas fa-circle text-success"></i>@endif</td>
    </tr>
  @endforeach
</table>
