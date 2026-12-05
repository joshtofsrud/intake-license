{{-- Hero public renderer (Phase 2 v2 fields) --}}
@php
  // Height presets (Layout tab)
  $heights = ['small'=>'380px','medium'=>'520px','large'=>'680px','fullscreen'=>'100vh'];
  $height  = $heights[$c['height'] ?? 'large'] ?? '680px';

  // Padding presets (Layout tab)
  $padTokens = ['none'=>'0','compact'=>'40px','normal'=>'80px','spacious'=>'120px'];
  $padTop    = $padTokens[$c['padding_top']    ?? 'normal'] ?? '80px';
  $padBot    = $padTokens[$c['padding_bottom'] ?? 'normal'] ?? '80px';

  // Alignment
  $hAlign = $c['text_align']     ?? 'left';      // left | center | right
  $vAlign = $c['vertical_align'] ?? 'center';    // top | center | bottom
  $vAlignCss = ['top'=>'flex-start','center'=>'center','bottom'=>'flex-end'][$vAlign] ?? 'center';

  // Content sizing
  $maxW = (int)($c['content_max_width'] ?? 680);
  if ($maxW < 320 || $maxW > 1600) $maxW = 680;

  // Background
  $bgMode  = $c['bg_mode'] ?? 'color';
  $bgColor = $c['bg_color'] ?? '#1a1a1a';
  $gradFrom= $c['bg_gradient_from'] ?? '#1a1a1a';
  $gradTo  = $c['bg_gradient_to']   ?? '#0a0a0a';
  $gradDeg = (int)($c['bg_gradient_angle'] ?? 135);
    $vidUrl  = trim((string) ($c['bg_video_url'] ?? ''));
    if ($vidUrl !== '' && ! preg_match('#^(https?://|/)#i', $vidUrl)) $vidUrl = '';
    $vidType = preg_match('/\.webm($|\?)/i', $vidUrl) ? 'video/webm' : 'video/mp4';
    $vidDim  = max(0, min(85, (int) ($c['bg_video_dim'] ?? 40))) / 100;
    $vidMob  = ! empty($c['bg_video_mobile']) && ! in_array((string) $c['bg_video_mobile'], ['0', 'false'], true);
    $vidPoster = trim((string) ($c['bg_image_url'] ?? ''));
  $imgUrl  = $c['bg_image_url'] ?? '';
  $imgPos  = $c['bg_image_position'] ?? 'center';
  $imgSize = $c['bg_image_size'] ?? 'cover';

  // Overlay
  $overlayOpacity = max(0, min(100, (int)($c['bg_overlay_opacity'] ?? 45)));
  $overlayColor   = $c['bg_overlay_color'] ?? '#000000';
  // bake overlay alpha into rgba so the veil keeps
  // opacity:1; browsers drop backdrop-filter blur when the element's own
  // opacity is < 1, which silently disabled the Background blur control.
  $_ovh = ltrim($overlayColor, '#');
  if (strlen($_ovh) === 3) { $_ovh = $_ovh[0].$_ovh[0].$_ovh[1].$_ovh[1].$_ovh[2].$_ovh[2]; }
  if (strlen($_ovh) !== 6) { $_ovh = '000000'; }
  $overlayRgba = 'rgba('.hexdec(substr($_ovh,0,2)).','.hexdec(substr($_ovh,2,2)).','.hexdec(substr($_ovh,4,2)).','.round($overlayOpacity / 100, 3).')';

  // parallax + blur (image mode only; ?? everywhere,
  // pre-249 rows lack these keys).
  $hasImage   = $bgMode === 'image' && $imgUrl;
  $parallaxOn = $hasImage && (($c['bg_parallax'] ?? '0') === '1');
  $pDepth     = max(0, min(70, (int)($c['bg_parallax_depth'] ?? 35))) / 100;
  $blurPx     = max(0, min(14, (int)($c['bg_blur'] ?? 0)));
  // Veil replaces the ::before overlay whenever a separate layer is needed.
  $useVeil    = $hasImage && ($parallaxOn || $blurPx > 0);

  // Colors
  // MARKER-WEB-TEMPLATES: white suits a photo; words on the page colour use the site's text colour
  $textColor     = ($c['text_color'] ?? '') ?: ($hasImage ? '#ffffff' : \App\Support\SiteLook::c('text', '#ffffff'));
  // Use ?? (null-coalesce) not ?: (truthy-or). Older
  // hero rows seeded before G19 don't have these keys, so ?: blows up on
  // "undefined array key". ?? checks for existence first.
  $textColorBody = ($c['text_color_body'] ?? '') ?: null;
  $accentColor   = ($c['accent_color']    ?? '') ?: null;
  // On a plain colour the words must be readable against it (stock white on a white page was a blank hero).
  $heroFixedBody = false;
  if (! $hasImage && $bgMode === 'color') {
      $heroWas   = $textColor;
      $textColor = \App\Support\SiteLook::readable($textColor, $bgColor);
      if ($textColor !== $heroWas && $textColorBody === null) {
          $textColorBody = \App\Support\SiteLook::readable('rgba(255,255,255,0.7)', $bgColor, true);
      }
  }

  // Buttons — prefer buttons[] array, fall back to legacy cta_primary/secondary
  $buttons = $c['buttons'] ?? [];
  if (is_string($buttons)) { $d = json_decode($buttons, true); $buttons = is_array($d) ? $d : []; }
  if (!is_array($buttons)) $buttons = [];
  $heroPill = ($c['buttons_style'] ?? 'separate') === 'pill';
  if (empty($buttons) && ! array_key_exists('buttons', $c) && !empty($c['cta_primary_label'] ?? '')) {
      $buttons[] = ['label' => $c['cta_primary_label'], 'url' => $c['cta_primary_url'] ?? '/', 'style' => 'primary'];
      if (!empty($c['cta_secondary_label'] ?? '')) {
          $buttons[] = ['label' => $c['cta_secondary_label'], 'url' => $c['cta_secondary_url'] ?? '#', 'style' => 'outline'];
      }
  }

  // Headline rendering — preserve \n, wrap accent_words in a span if present
  $headlineHtml = e($c['headline'] ?? '');
  $accentWords  = trim($c['accent_words'] ?? '');
  if ($accentWords !== '' && stripos($headlineHtml, e($accentWords)) !== false) {
      $headlineHtml = str_ireplace(
          e($accentWords),
          '<span class="p-hero-accent">' . e($accentWords) . '</span>',
          $headlineHtml
      );
  }
  $headlineHtml = nl2br($headlineHtml);

  // Advanced
  $anchorId    = trim($c['anchor_id'] ?? '');
  $customClass = trim($c['custom_classes'] ?? '');
  $hideMobile  = !empty($c['hide_on_mobile']);
  $hideDesktop = !empty($c['hide_on_desktop']);

  // typography size overrides. Auto preserves the
  // responsive clamp() default; named presets use fixed sizes.
  $headlineSizeMap = [
      'auto'   => 'clamp(32px, 6vw, 64px)',
      'small'  => '32px',
      'medium' => '44px',
      'large'  => '56px',
      'xl'     => '72px',
  ];
  $subheadingSizeMap = [
      'xs'     => '14px',
      'small'  => '16px',
      'medium' => 'clamp(16px, 2vw, 20px)',
      'large'  => '22px',
      'xl'     => '26px',
  ];
  $headlineSize   = $headlineSizeMap[$c['headline_size']   ?? 'auto']   ?? $headlineSizeMap['auto'];
  $subheadingSize = $subheadingSizeMap[$c['subheading_size'] ?? 'medium'] ?? $subheadingSizeMap['medium'];

  // Stable per-section instance class so styles scope cleanly
  $instId = 'p-hero-' . ($section->id ?? uniqid());

  // MARKER-WEB-TEMPLATES: "Photo and text" puts the hero photo beside the words
  $heroPhoto = trim((string) ($c['hero_photo'] ?? ''));
  $heroSplit = ($c['hero_layout'] ?? '') === 'split' && $heroPhoto !== '';
@endphp

<style>
.{{ $instId }} {
  min-height: {{ $height }};
  display: flex;
  align-items: {{ $vAlignCss }};
  position: relative;
  overflow: hidden;
  padding-top: {{ $padTop }};
  padding-bottom: {{ $padBot }};
  @if($bgMode === 'image' && $imgUrl && !$parallaxOn)
  background-color: {{ $bgColor }};
  background-image: url('{{ $imgUrl }}');
  background-size: {{ $imgSize }};
  background-position: {{ $imgPos }};
  @elseif($parallaxOn)
  background-color: {{ $bgColor }}; {{-- image moves to .p-hero-bg --}}
  @elseif($bgMode === 'gradient')
  background: linear-gradient({{ $gradDeg }}deg, {{ $gradFrom }} 0%, {{ $gradTo }} 100%);
  @else
  background-color: {{ $bgColor }};
  @endif
}
@if($bgMode === 'image' && $imgUrl && $overlayOpacity > 0 && !$useVeil)
.{{ $instId }}::before {
  content: '';
  position: absolute; inset: 0;
  background: {{ $overlayColor }};
  opacity: {{ $overlayOpacity / 100 }};
  pointer-events: none;
}
@endif
@if($parallaxOn)
.{{ $instId }} .p-hero-bg {
  position: absolute;
  left: 0; right: 0; top: -18%; bottom: -18%;
  background-color: {{ $bgColor }};
  background-image: url('{{ $imgUrl }}');
  background-size: {{ $imgSize }};
  background-position: {{ $imgPos }};
  will-change: transform;
  z-index: 0;
  pointer-events: none;
}
@endif
@if($useVeil)
.{{ $instId }} .p-hero-veil {
  position: absolute; inset: 0;
  @if($overlayOpacity > 0)
  background: {{ $overlayRgba }};
  @endif
  @if($blurPx > 0)
  backdrop-filter: blur({{ $blurPx }}px);
  -webkit-backdrop-filter: blur({{ $blurPx }}px);
  @endif
  z-index: 0;
  pointer-events: none;
}
@endif
@if(!empty($c['_fade_to']) && $bgMode === 'image')
/* MARKER-HERO-IMAGE-FADE: the photo's bottom edge melts into the section below */
.{{ $instId }}::after {
  content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: min(45%, 320px);
  background: linear-gradient(to bottom, transparent, {{ $c['_fade_to'] }});
  z-index: 0; pointer-events: none;
}
@endif
.{{ $instId }} .p-hero-content {
  position: relative;
  z-index: 1;
  color: {{ $textColor }};
  width: 100%;
  max-width: {{ $maxW }}px;
  padding: 0 clamp(20px, 5vw, 48px);
  text-align: {{ $hAlign }};
  {{-- always center the content area so it keeps its side
       gutter at any alignment; text_align controls text only (matches
       cta_banner + the grid sections, instead of pinning left-aligned heroes
       to the viewport edge). --}}
  margin-left: auto; margin-right: auto;
}
.{{ $instId }} .p-hero-eyebrow {
  display: inline-block;
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.12em;
  color: {{ $accentColor ?? $textColor }};
  margin-bottom: 18px;
  opacity: .9;
}
.{{ $instId }} .p-hero-headline {
  font-size: {{ $headlineSize }};
  font-weight: 600;
  line-height: 1.08;
  letter-spacing: -.025em;
  margin: 0 0 20px;
  color: {{ $textColor }};
}
.{{ $instId }} .p-hero-accent {
  /* color only; weight inherits from headline */
  color: {{ $accentColor ?? \App\Support\SiteLook::c('accent', '#BEF264') }};
}
.{{ $instId }} .p-hero-sub {
  font-size: {{ $subheadingSize }};
  line-height: 1.55;
  color: {{ $textColorBody ?? ($hasImage ? 'rgba(255,255,255,0.7)' : \App\Support\SiteLook::c('muted', 'rgba(255,255,255,0.7)')) }};
  margin: 0 0 28px;
  max-width: 540px;
  @if($hAlign === 'center')
  margin-left: auto; margin-right: auto;
  @elseif($hAlign === 'right')
  margin-left: auto;
  @endif
}
.{{ $instId }} .p-hero-actions {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  @if($hAlign === 'center')
  justify-content: center;
  @elseif($hAlign === 'right')
  justify-content: flex-end;
  @endif
}
.{{ $instId }} .p-hero-btn {
  display: inline-flex;
  align-items: center;
  padding: 12px 22px;
  border-radius: 6px;
  font-size: 14px;
  font-weight: 500;
  text-decoration: none;
  transition: all 0.15s;
  border: 1px solid transparent;
}
.{{ $instId }} .p-hero-btn--primary {
  background: {{ $accentColor ?? \App\Support\SiteLook::c('accent', '#BEF264') }};
  color: {{ $accentColor ? '#0a1a00' : \App\Support\SiteLook::c('accent_text', '#0a1a00') }};
}
.{{ $instId }} .p-hero-btn--primary:hover { filter: brightness(1.05); }
.{{ $instId }} .p-hero-btn--outline {
  background: transparent;
  color: {{ $textColor }};
  border-color: {{ $textColor }};
  opacity: .85;
}
.{{ $instId }} .p-hero-btn--outline:hover { opacity: 1; }
.{{ $instId }} .p-hero-btn--ghost {
  background: rgba(255,255,255,0.06);
  color: {{ $textColor }};
}
.{{ $instId }} .p-hero-btn--ghost:hover { background: rgba(255,255,255,0.12); }
.{{ $instId }} .p-hero-btn--link {
  background: transparent;
  color: {{ $textColor }};
  padding: 12px 0;
  text-decoration: underline;
  text-underline-offset: 4px;
}
.{{ $instId }} .p-hero-pill { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 5px; border-radius: 999px; max-width: 100%; background: rgba(10,10,10,.45); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); border: 1px solid rgba(255,255,255,.14); }
.{{ $instId }} .p-hero-pill .p-hero-btn { border-radius: 999px; }
.{{ $instId }} .p-hero-btn--pilllink { background: transparent; color: {{ $textColor }}; opacity: .85; }
.{{ $instId }} .p-hero-btn--pilllink { transition: background-color .2s ease, opacity .2s ease; }
.{{ $instId }} .p-hero-btn--pilllink:hover, .{{ $instId }} .p-hero-btn--pilllink:focus-visible { opacity: 1; background: color-mix(in srgb, {{ $textColor }} 12%, transparent); }
.{{ $instId }} .p-hero-btn--pilllink:hover { opacity: 1; }
@media (max-width: 600px) {
  .{{ $instId }} .p-hero-pill { display: flex; flex-direction: column; width: 100%; border-radius: 22px; gap: 2px; padding: 6px; }
  .{{ $instId }} .p-hero-pill .p-hero-btn { width: 100%; justify-content: center; text-align: center; box-sizing: border-box; }
}
.{{ $instId }} .p-hero-footnote {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 12px;
  color: {{ $textColorBody ?? ($hasImage ? 'rgba(255,255,255,0.5)' : \App\Support\SiteLook::c('muted', 'rgba(255,255,255,0.5)')) }};
  margin-top: 24px;
}
@if($heroSplit)
.{{ $instId }} .p-hero-split { position: relative; z-index: 1; width: 100%; max-width: var(--p-page-max, 1200px); margin: 0 auto; padding: 0 clamp(20px, 5vw, 48px); display: grid; grid-template-columns: 1.05fr 1fr; gap: clamp(24px, 4vw, 56px); align-items: center; }
.{{ $instId }} .p-hero-split .p-hero-content { padding: 0; max-width: none; margin: 0; }
.{{ $instId }} .p-hero-photo { aspect-ratio: 4 / 3.4; border-radius: calc(var(--p-card-r, 12px) * 1.6); background-size: cover; background-position: center; }
@media (max-width: 768px) { .{{ $instId }} .p-hero-split { grid-template-columns: 1fr; } }
@endif
@if($hideMobile)
@media (max-width: 768px) { .{{ $instId }} { display: none; } }
@endif
@if($hideDesktop)
@media (min-width: 769px) { .{{ $instId }} { display: none; } }
@endif
</style>

<section class="{{ $instId }} p-hero {{ $customClass }}" @if($anchorId) id="{{ $anchorId }}" @endif>
@if($vidUrl !== '')
{{-- muted, looped, inline; the background image (if any) is the poster and the fallback --}}
<style>
  .{{ $instId }} { position: relative; overflow: hidden; isolation: isolate; }
  .{{ $instId }} > .p-hero-video, .{{ $instId }} > .p-hero-vdim { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: -1; } /* behind everything in the hero, above its background */
  .{{ $instId }} > .p-hero-video { object-fit: cover; }
  .{{ $instId }} > .p-hero-vdim { background: rgba(0,0,0,{{ $vidDim }}); }
  @if(! $vidMob) @media (max-width: 768px) { .{{ $instId }} > .p-hero-video { display: none; } } @endif
  @media (prefers-reduced-motion: reduce) { .{{ $instId }} > .p-hero-video { display: none; } }
</style>
<video class="p-hero-video" autoplay muted loop playsinline preload="metadata" @if($vidPoster !== '') poster="{{ $vidPoster }}" @endif aria-hidden="true"><source src="{{ $vidUrl }}" type="{{ $vidType }}"></video>
<div class="p-hero-vdim" aria-hidden="true"></div>
@endif

  {{-- layered background: bg (moves) under veil (overlay+blur) under content. --}}
  @if($parallaxOn)<div class="p-hero-bg" data-ia-parallax="{{ $pDepth }}"></div>@endif
  @if($useVeil)<div class="p-hero-veil"></div>@endif
  @php
    // MARKER-SHOP-HERO-SCROLL-FX: same Scroll effect as the intake.works hero (0 = off)
    $hfxP = max(0, min(100, (int) ($c['scroll_parallax'] ?? 0)));
    $hfxF = max(0, min(100, (int) ($c['scroll_fade'] ?? 0)));
    $hfxB = max(0, min(20,  (int) ($c['scroll_blur'] ?? 0)));
    $hfxOn = $hfxP || $hfxF || $hfxB;
  @endphp
  @if($heroSplit)<div class="p-hero-split">@endif
  <div class="p-hero-content" @if($hfxOn) data-hfx="{{ $hfxP }},{{ $hfxF }},{{ $hfxB }}" @endif>
    @if(!empty($c['eyebrow']))
      <div class="p-hero-eyebrow">{{ $c['eyebrow'] }}</div>
    @endif

    @if(!empty($c['headline']))
      <h1 class="p-hero-headline">{!! $headlineHtml !!}</h1>
    @endif

    @if(!empty($c['subheading']))
      <p class="p-hero-sub">{!! nl2br(e($c['subheading'])) !!}</p>{{-- MARKER-TEXT-BREAKS --}}
    @endif

    @if(count($buttons) > 0)
      <div class="p-hero-actions">
        @if($heroPill) <span class="p-hero-pill"> @endif
        @foreach($buttons as $btn)
          @php $style = ($heroPill && ! $loop->first) ? 'pilllink' : ($btn['style'] ?? 'primary'); @endphp
          @if(!empty($btn['label']))
            <a href="{{ $btn['url'] ?? '#' }}" class="p-hero-btn p-hero-btn--{{ $style }}">
              {{ $btn['label'] }}
            </a>
          @endif
        @endforeach
        @if($heroPill) </span> @endif
      </div>
    @endif

    @if(!empty($c['note']))
      <div class="p-hero-footnote">{{ $c['note'] }}</div>
    @endif
  </div>
  @if($heroSplit)
    <div class="p-hero-photo" style="background-image:url('{{ $heroPhoto }}')" role="img" aria-label=""></div>
  </div>
  @endif
</section>
@if($hfxOn)
<script>
/* MARKER-SHOP-HERO-SCROLL-FX: content drifts, fades and blurs as the hero scrolls away */
(function () {
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var fx = document.querySelector('.{{ $instId }} .p-hero-content[data-hfx]');
  if (!fx || fx.dataset.hfxReady) return;
  fx.dataset.hfxReady = '1';
  var v = fx.dataset.hfx.split(',').map(Number), P = v[0] / 100, F = v[1] / 100, B = v[2];
  var sec = fx.closest('section'), raf = 0;
  fx.style.willChange = 'transform, opacity, filter';
  function paint() {
    raf = 0;
    var r = sec.getBoundingClientRect(), gone = Math.max(0, -r.top), h = Math.max(1, r.height);
    var t = Math.min(1, gone / h);
    fx.style.transform = P ? 'translate3d(0,' + (gone * P * 0.6).toFixed(1) + 'px,0)' : '';
    fx.style.opacity = F ? String(Math.max(0, 1 - t * F * 1.6)) : '';
    fx.style.filter = B ? 'blur(' + (t * B).toFixed(2) + 'px)' : '';
  }
  function onScroll() { if (!raf) raf = requestAnimationFrame(paint); }
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  paint();
})();
</script>
@endif

@if($parallaxOn)
{{-- one shared rAF-throttled driver per page, bound once
     no matter how many parallax heroes render. transform-based (never
     background-attachment:fixed). prefers-reduced-motion disables entirely. --}}
<script>
(function () {
  if (window.__iaParallaxBound) return;
  window.__iaParallaxBound = true;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var ticking = false;
  function frame() {
    var els = document.querySelectorAll('[data-ia-parallax]');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      var host = el.parentElement;
      if (!host) continue;
      var r = host.getBoundingClientRect();
      var vh = window.innerHeight || document.documentElement.clientHeight || 1;
      if (r.bottom < -200 || r.top > vh + 200) continue;
      var d = parseFloat(el.getAttribute('data-ia-parallax')) || 0.35;
      var h = r.height || 1;
      // progress: 0 as the section enters from the bottom -> 1 as it leaves
      // past the top. Travel is capped to the bg-layer overhang (CSS 18% each
      // side) so the image always covers the section, regardless of where the
      // section sits on the page. depth (0..0.70) scales the travel.
      var progress = (vh - r.top) / (vh + h);
      if (progress < 0) progress = 0; else if (progress > 1) progress = 1;
      var amp = h * 0.18 * (d / 0.70);
      var shift = (0.5 - progress) * 2 * amp;
      el.style.transform = 'translate3d(0,' + shift.toFixed(1) + 'px,0)';
    }
    ticking = false;
  }
  function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(frame); } }
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
  frame();
})();
</script>
@endif
