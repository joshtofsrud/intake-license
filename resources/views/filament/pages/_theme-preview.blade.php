{{-- Mini admin preview drawn with the passed-in colour values.
     MARKER-UNIFIED-ADMIN: one look. $tokens: token_key => value from the
     form state; anything missing falls back to the value the look ships with. --}}

@php
    $d = \App\Support\AdminLook::defaults();
    $g = fn ($k) => ($tokens[$k] ?? '') !== '' ? $tokens[$k] : ($d[$k] ?? '');
@endphp

<div style="background-color: {{ $g('ia-bg') }};
            background-image: radial-gradient(420px 180px at 20% -10%, {{ $g('ia-glow-1') }}, transparent 60%), radial-gradient(320px 170px at 100% 0%, {{ $g('ia-glow-2') }}, transparent 60%);
            border: 1px solid {{ $g('ia-border') }};
            border-radius: 12px; overflow: hidden;
            box-shadow: 0 6px 22px rgba(0,0,0,.10);
            color: {{ $g('ia-text') }}; font-size: 12px;">

    {{-- Top bar --}}
    <div style="margin: 8px 8px 0; padding: 7px 10px; border-radius: 9px;
                background: {{ $g('ia-glass') }}; border: 1px solid {{ $g('ia-border-strong') }};
                display: flex; align-items: center; gap: 8px;">
        <div style="font-weight: 600; font-size: 11.5px;">Shop name</div>
        <div style="flex: 1; max-width: 150px; margin: 0 auto; height: 18px; border-radius: 6px;
                    background: {{ $g('ia-input-bg') }}; border: 1px solid {{ $g('ia-border') }};
                    color: {{ $g('ia-text-dim') }}; font-size: 9.5px; display: flex; align-items: center; padding: 0 7px;">Search</div>
        <div style="width: 18px; height: 18px; border-radius: 50%; background: {{ $g('ia-surface-2') }};
                    border: 1px solid {{ $g('ia-border-strong') }};"></div>
    </div>

    <div style="display: grid; grid-template-columns: 124px 1fr; min-height: 300px;">

        {{-- Sidebar --}}
        <div style="padding: 12px 6px 12px 8px; color: {{ $g('ia-side-text') }};">
            <div style="padding: 6px 10px; font-size: 11px; border-radius: 7px; font-weight: 600;
                        background: {{ $g('ia-side-active-bg') }}; color: {{ $g('ia-side-active-text') }};">Dashboard</div>
            <div style="padding: 6px 10px; font-size: 11px;">Register</div>
            <div style="padding: 6px 10px; font-size: 11px;">Schedule</div>
            <div style="padding: 10px 10px 4px; font-size: 8.5px; letter-spacing: .1em; text-transform: uppercase;
                        color: {{ $g('ia-side-section') }}; font-weight: 600;">Manage</div>
            <div style="padding: 6px 10px; font-size: 11px;">Services</div>
        </div>

        {{-- Main --}}
        <div style="padding: 14px 16px 16px 10px;">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                <div style="font-size: 15px; font-weight: 700; letter-spacing: -.01em; flex: 1;">Good evening</div>
                <div style="border: 1px solid {{ $g('ia-border-strong') }}; border-radius: 7px; padding: 4px 9px;
                            font-size: 10px; font-weight: 600;">New sale</div>
                <div style="background: {{ $g('ia-accent') }}; color: {{ $g('ia-accent-text') }};
                            border-radius: 7px; padding: 4px 9px; font-size: 10px; font-weight: 600;">New booking</div>
            </div>

            {{-- Number strip --}}
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); margin-bottom: 12px;
                        border-top: 1px solid {{ $g('ia-border') }}; border-bottom: 1px solid {{ $g('ia-border') }};">
                @foreach([['Booked','8'],['In progress','6'],['Sales','$1,486']] as $i => $stat)
                    <div style="padding: 9px 10px; {{ $i ? 'border-left: 1px solid ' . $g('ia-border') . ';' : '' }}">
                        <div style="font-size: 8.5px; text-transform: uppercase; letter-spacing: .08em;
                                    color: {{ $g('ia-text-dim') }}; font-weight: 600; margin-bottom: 3px;">{{ $stat[0] }}</div>
                        <div style="font-size: 15px; font-weight: 700; letter-spacing: -.01em;">{{ $stat[1] }}</div>
                    </div>
                @endforeach
            </div>

            {{-- Rows --}}
            <div style="background: {{ $g('ia-surface') }}; border: 1px solid {{ $g('ia-border') }}; border-radius: 9px;">
                @foreach([['9:00','Sarah C.','Tune-up','Ready'],['10:30','Marcus R.','Brake bleed','Waiting']] as $i => $row)
                    <div style="display: grid; grid-template-columns: 40px 1fr auto;
                                gap: 10px; align-items: center; padding: 8px 12px;
                                {{ $i ? 'border-top: 1px solid ' . $g('ia-border') . ';' : '' }}">
                        <div style="font-variant-numeric: tabular-nums; font-size: 10.5px; color: {{ $g('ia-text-muted') }};">{{ $row[0] }}</div>
                        <div>
                            <div style="font-weight: 500; font-size: 11.5px;">{{ $row[1] }}</div>
                            <div style="font-size: 10px; color: {{ $g('ia-text-muted') }};">{{ $row[2] }}</div>
                        </div>
                        <div style="font-size: 10.5px; color: {{ $g('ia-link') }};">{{ $row[3] }} →</div>
                    </div>
                @endforeach
            </div>

            {{-- Calendar shading --}}
            <div style="display: flex; gap: 3px; margin-top: 12px; align-items: center;">
                @foreach([.14, .3, .5, .7, .9] as $o)
                    <div style="width: 22px; height: 16px; border-radius: 4px; background: {{ $g('ia-tint') }}; opacity: {{ $o }};"></div>
                @endforeach
                <div style="margin-left: 8px; font-size: 9.5px; color: {{ $g('ia-text-dim') }};">Calendar shading</div>
            </div>
        </div>
    </div>
</div>

{{-- Staff email button --}}
<div style="margin-top: 14px; background: #f4f4f2; border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 14px 16px;">
    <div style="font-size: 10px; text-transform: uppercase; letter-spacing: .12em; font-weight: 600; color: #777; margin-bottom: 8px;">Staff email button</div>
    <div style="display: inline-block; background: {{ $g('ia-email-accent') }}; color: {{ $g('ia-email-accent-text') }};
                border-radius: 8px; padding: 9px 18px; font-size: 13px; font-weight: 700;">Set up my account →</div>
</div>
