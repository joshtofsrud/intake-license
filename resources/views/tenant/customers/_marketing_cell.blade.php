{{-- Marketing consent for one customer in the list: a quiet On / Off that opens
     into the switch when clicked. $withWord spells it out ("Marketing off") where
     there is no column heading to say what it is (the phone list). --}}
@php $mkWord = ! empty($withWord); @endphp
@if(! $c->email)
  <span class="cm-mk-none" title="No email on file">{{ $mkWord ? 'No email' : '—' }}</span>
@else
  <span class="cm-mk">
    <button type="button" class="cm-mk-lbl {{ $accepts ? 'is-on' : '' }}" @if($mkWord) data-word="1" @endif
      title="{{ $accepts ? 'Accepts marketing email. Click to change.' : 'Not opted in. Click to change.' }}"
      onclick="cmOpen(this)">{{ $mkWord ? 'Marketing ' . ($accepts ? 'on' : 'off') : ($accepts ? 'On' : 'Off') }}</button>
    <label class="cm-toggle">
      <input type="checkbox" {{ $accepts ? 'checked' : '' }} onchange="cmToggle(this, '{{ $c->id }}')" aria-label="Accepts marketing email">
      <span></span>
    </label>
  </span>
@endif
