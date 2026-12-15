<table class="table table-bordered" id="event-table">
  <thead>
    <tr>
      <th style="width: 20%;">Attribute</th>
      <th style="width: 80%;">Details</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>Title</td>
      <td>{{ $event->title }}</td>
    </tr>
    <tr>
      <td>Description</td>
      <td><div style="height: 100px; overflow: auto;">{{ $event->description }}</div></td>
    </tr>
    <tr>
      <td>Who</td>
      <td>{{ $event->who }}</td>
    </tr>
    <tr>
      <td>Start</td>
      <td>{{ $event->start }}</td>
    </tr>
    <tr>
      <td>End</td>
      <td>{{ $event->end }}</td>
    </tr>
    <tr>
      <td>Location</td>
      <td>{{ $event->location }}</td>
    </tr>
  </tbody>
</table>
