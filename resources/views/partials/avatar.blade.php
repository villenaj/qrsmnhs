{{-- Employee photo, or their initials when there is none. --}}
@php($size = $size ?? 30)
@if ($employee->photo_url)
  <img class="rounded-circle me-2 flex-shrink-0" width="{{ $size }}" height="{{ $size }}" style="object-fit: cover;" src="{{ $employee->photo_url }}" alt="">
@else
  <span class="rounded-circle me-2 flex-shrink-0 d-inline-flex align-items-center justify-content-center bg-secondary text-white"
        style="width: {{ $size }}px; height: {{ $size }}px; font-size: {{ round($size * 0.4) }}px;">{{ mb_substr($employee->firstname, 0, 1) }}{{ mb_substr($employee->lastname, 0, 1) }}</span>
@endif
