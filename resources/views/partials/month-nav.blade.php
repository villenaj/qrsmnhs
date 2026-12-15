{{-- Previous / next month buttons. $month (Carbon), $params (other query values to keep). --}}
<div class="btn-group">
  <a class="btn btn-outline-secondary" href="{{ request()->url() }}?{{ http_build_query($params + ['month' => $month->copy()->subMonth()->format('Y-m')]) }}"><i class="fas fa-chevron-left me-1"></i> Previous</a>
  @if ($month->copy()->addMonth()->lte(now()))
    <a class="btn btn-outline-secondary" href="{{ request()->url() }}?{{ http_build_query($params + ['month' => $month->copy()->addMonth()->format('Y-m')]) }}">Next <i class="fas fa-chevron-right ms-1"></i></a>
  @endif
</div>
