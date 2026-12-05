{{-- MARKER-UNIFIED-ADMIN: the setup wizard wears the admin look (the colors
     master admin sets under Theme) instead of its own black-and-lime palette.
     Every theme token is written out as --ia-*, and the wizard's own variable
     names point at them, so the steps' existing styles need no renaming.
     Included last in <head>, so it wins over the layout's stock colors. --}}
@php
  $lk = fn (string $k) => \App\Support\AdminLook::value($k);
  $lkAll = array_keys(\App\Support\AdminLook::defaults());
@endphp
<style>
  :root{
    @foreach($lkAll as $k)--{{ $k }}:{{ $lk($k) }};@endforeach

    --ia-font:'Inter',-apple-system,BlinkMacSystemFont,sans-serif;--ia-violet:#c4b5fd;
    --bg:var(--ia-bg);--bg-2:var(--ia-surface);--bg-3:var(--ia-surface-2);
    --line:var(--ia-border);--line-2:var(--ia-border-strong);
    --text:var(--ia-text);--text-2:var(--ia-text-muted);--text-3:var(--ia-text-muted);--text-4:var(--ia-text-dim);
    --lime:var(--ia-accent);--lime-text:var(--ia-accent-text);
  }
  html{background:var(--ia-bg)}
  body{background-color:var(--ia-bg);background-image:radial-gradient(1200px 520px at 20% -10%,var(--ia-glow-1),transparent 60%),radial-gradient(900px 500px at 100% 0%,var(--ia-glow-2),transparent 55%);background-repeat:no-repeat;background-attachment:fixed;min-height:100vh}
  /* one quiet panel, not a box inside a box */
  .screen{background:color-mix(in srgb,var(--ia-surface) 72%,transparent);border-color:var(--ia-border)}
  .step-pill{background:transparent}
  .step-pill.active{border-color:var(--ia-tint);background:var(--ia-accent-soft)}
  .step-pill.active .step-num,.screen-eyebrow,.step-pill.done::after{color:var(--ia-tint)}
  .err{background:color-mix(in srgb,var(--ia-bad) 12%,transparent);color:var(--ia-bad);border-color:color-mix(in srgb,var(--ia-bad) 30%,transparent)}
  input:focus,select:focus,textarea:focus{border-color:var(--ia-tint)!important;outline:none}
</style>
