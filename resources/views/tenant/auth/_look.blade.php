{{-- MARKER-UNIFIED-ADMIN: the staff sign-in pages wear the admin look (the
     same colors master admin sets under Theme), not the shop's brand color.
     Included last in <head>, so it wins over each page's own colors. --}}
@php $lk = fn (string $k) => \App\Support\AdminLook::value($k); @endphp
<style>
  :root{--bg:{{ $lk('ia-bg') }};--bg2:{{ $lk('ia-glass') }};--text:{{ $lk('ia-text') }};--muted:{{ $lk('ia-text-muted') }};--border:{{ $lk('ia-border-strong') }}}
  body{color:var(--text);background-color:var(--bg);background-image:radial-gradient(1200px 520px at 20% -10%,{{ $lk('ia-glow-1') }},transparent 60%),radial-gradient(900px 500px at 100% 0%,{{ $lk('ia-glow-2') }},transparent 60%);background-attachment:fixed}
  .card{background:var(--bg2);-webkit-backdrop-filter:blur(14px);backdrop-filter:blur(14px)}
  input:focus{border-color:{{ $lk('ia-tint') }}}
</style>
