{{-- MARKER-RESOURCE-TYPES: compact colour control — one swatch, palette on click.
     Expects $swatches, $usedColors, $selected, $name (null for list rows), $rid. --}}
<div class="rs-color" data-value="{{ $selected }}">
  @if($name)<input type="hidden" name="{{ $name }}" value="{{ $selected }}">@endif
  <button type="button" class="rs-color-btn" title="Colour"><i style="background:{{ $selected }}"></i></button>
  <div class="rs-pop">
    <div class="rs-sw">
      @foreach($swatches as $hex)
        <button type="button" data-hex="{{ $hex }}"
          class="{{ strtoupper($hex) === strtoupper((string) $selected) ? 'is-sel' : '' }} {{ in_array(strtoupper($hex), $usedColors, true) && strtoupper($hex) !== strtoupper((string) $selected) ? 'is-used' : '' }}"
          style="background:{{ $hex }}" title="{{ $hex }}"></button>
      @endforeach
    </div>
    <div class="rs-pop-foot"><i></i>Already used on your calendar</div>
  </div>
</div>
