@props(['slip'])

@once
    <style>
        .betly-won-backdrop {
            position: fixed;
            inset: 0;
            z-index: 120;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            overflow-y: auto;
            background: rgba(3, 14, 10, .62);
            -webkit-backdrop-filter: blur(5px);
            backdrop-filter: blur(5px);
            animation: betlyWonFade .25s ease-out both;
        }
        .betly-won-card {
            position: relative;
            margin: auto;
            width: 33.333vw;
            min-width: 300px;
            max-width: 420px;
            max-height: calc(100dvh - 24px);
            overflow-y: auto;
            border-radius: 26px;
            background: #fbfcf9;
            color: #1c1e19;
            box-shadow: 0 32px 90px rgba(4, 18, 12, .42), 0 0 0 1px rgba(0, 0, 0, .05);
            animation: betlyWonIn .45s cubic-bezier(.2, 1.1, .3, 1) both;
            font-family: "Instrument Sans", ui-sans-serif, system-ui, sans-serif;
        }
        .betly-won-card * { box-sizing: border-box; }
        .betly-won-close {
            position: absolute;
            top: 14px;
            right: 14px;
            z-index: 2;
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            border: 1px solid rgba(0, 0, 0, .06);
            border-radius: 999px;
            background: rgba(255, 255, 255, .85);
            color: #6f7367;
            cursor: pointer;
        }
        .betly-won-close:hover { background: #fff; color: #1c1e19; }
        .betly-won-hero {
            position: relative;
            overflow: hidden;
            padding: 20px 16px 14px;
            text-align: center;
            background: radial-gradient(circle at 50% -10%, rgba(31, 122, 77, .18), transparent 56%);
        }
        .betly-won-confetti { position: absolute; border-radius: 2px; opacity: .75; }
        .betly-won-medallion {
            position: relative;
            display: grid;
            place-items: center;
            width: 150px;
            height: 150px;
            margin: 0 auto;
        }
        .betly-won-ring-1 { position: absolute; inset: 0; border-radius: 999px; background: rgba(31, 122, 77, .1); }
        .betly-won-ring-2 { position: absolute; inset: 12px; border-radius: 999px; background: rgba(31, 122, 77, .1); box-shadow: inset 0 0 0 1px rgba(31, 122, 77, .15); }
        .betly-won-ring-3 { position: absolute; inset: 26px; border-radius: 999px; background: rgba(31, 122, 77, .1); box-shadow: inset 0 0 0 1px rgba(31, 122, 77, .15); }
        .betly-won-trophy {
            position: relative;
            display: grid;
            place-items: center;
            width: 100px;
            height: 100px;
            border-radius: 999px;
            background: linear-gradient(180deg, #237f54, #15553a);
            color: #fde68a;
            box-shadow: 0 16px 34px rgba(31, 122, 77, .34), 0 0 0 4px #fff;
            animation: betlyWonFloat 3.6s ease-in-out infinite;
        }
        .betly-won-trophy svg { width: 54px; height: 54px; }
        .betly-won-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 2px;
            padding: 4px 11px;
            border-radius: 999px;
            background: #edf4ee;
            box-shadow: inset 0 0 0 1px rgba(31, 122, 77, .1);
            color: #1d7047;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        .betly-won-title {
            margin: 9px 0 0;
            color: #1c1e19;
            font-family: "Sora", ui-sans-serif, system-ui, sans-serif;
            font-size: 27px;
            font-weight: 800;
            letter-spacing: -.03em;
            line-height: 1.1;
        }
        .betly-won-subtitle {
            margin: 5px auto 0;
            max-width: 250px;
            color: #6f7367;
            font-size: 12px;
            line-height: 1.55;
        }
        .betly-won-body { padding: 0 16px 16px; }
        .betly-won-picks {
            overflow: hidden;
            border-radius: 16px;
            border: 1px solid #e3e9e2;
            background: #fff;
        }
        .betly-won-pick {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border-bottom: 1px solid #eef2ed;
        }
        .betly-won-pick:last-child { border-bottom: 0; }
        .betly-won-tick {
            display: grid;
            place-items: center;
            flex: 0 0 auto;
            width: 26px;
            height: 26px;
            border-radius: 999px;
            background: #edf4ee;
            color: #1d7047;
        }
        .betly-won-pick-main { min-width: 0; flex: 1; }
        .betly-won-pick-fixture { margin: 0; color: #1c1e19; font-size: 11.5px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .betly-won-pick-outcome { margin: 1px 0 0; color: #6f7367; font-size: 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .betly-won-pick-odds { color: #6f7367; font-family: "JetBrains Mono", ui-monospace, monospace; font-size: 10px; font-weight: 600; }
        .betly-won-more {
            padding: 7px 12px;
            border-top: 1px solid #eef2ed;
            background: #f8faf7;
            color: #6f7367;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 8.5px;
            font-weight: 700;
            letter-spacing: .08em;
            text-align: center;
            text-transform: uppercase;
        }
        .betly-won-stats { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 12px; }
        .betly-won-stat {
            padding: 10px 13px;
            border: 1px solid #e3e9e2;
            border-radius: 14px;
            background: #fff;
        }
        .betly-won-stat-label {
            margin: 0;
            color: #85897d;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
        }
        .betly-won-stat-value {
            margin: 3px 0 0;
            color: #1c1e19;
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 17px;
            font-weight: 700;
        }
        .betly-won-stat-value.is-green { color: #1d7047; }
        .betly-won-actions { display: flex; flex-direction: column; gap: 8px; margin-top: 14px; }
        .betly-won-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            height: 46px;
            border: 0;
            border-radius: 14px;
            background: #1f7a4d;
            color: #f7f5ee;
            font-size: 12.5px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }
        .betly-won-primary:hover { background: #1a6a42; }
        .betly-won-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 42px;
            border: 1px solid #d9ded7;
            border-radius: 14px;
            background: #fff;
            color: #464a40;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .betly-won-secondary:hover { background: #f7faf7; }
        @keyframes betlyWonIn { 0% { opacity: 0; transform: translateY(16px) scale(.96); } 100% { opacity: 1; transform: translateY(0) scale(1); } }
        @keyframes betlyWonFade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes betlyWonFloat { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }
        @media (max-width: 640px) {
            .betly-won-card { width: calc(100vw - 32px); min-width: 0; max-width: 320px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .betly-won-backdrop, .betly-won-card, .betly-won-trophy { animation: none !important; }
        }
    </style>
@endonce

<div class="betly-won-backdrop" role="dialog" aria-modal="true" aria-labelledby="slip-celebration-title">
    <div class="betly-won-card">
        <form method="POST" action="{{ route('slips.celebrate', $slip->share_token) }}">
            @csrf
            <button type="submit" class="betly-won-close" aria-label="Dismiss celebration">
                <i data-lucide="x" style="width:16px;height:16px"></i>
            </button>
        </form>

        <div class="betly-won-hero">
            <span class="betly-won-confetti" style="left:12%;top:26px;width:8px;height:8px;background:#e9b949;transform:rotate(14deg)"></span>
            <span class="betly-won-confetti" style="right:16%;top:34px;width:11px;height:5px;background:#57b585;transform:rotate(-12deg)"></span>
            <span class="betly-won-confetti" style="left:19%;top:102px;width:6px;height:6px;border-radius:99px;background:#2f8f5f"></span>
            <span class="betly-won-confetti" style="right:15%;top:106px;width:8px;height:8px;background:#f0c66d;transform:rotate(45deg)"></span>

            <div class="betly-won-medallion">
                <span class="betly-won-ring-1"></span>
                <span class="betly-won-ring-2"></span>
                <span class="betly-won-ring-3"></span>
                <span class="betly-won-trophy">
                    <svg viewBox="0 0 48 48" fill="none" aria-hidden="true">
                        <path d="M15 8h18v7c0 7.2-3.7 12-9 12s-9-4.8-9-12V8Z" fill="currentColor"/>
                        <path d="M15 11H9.5v3.5c0 4.3 2.4 7 6.4 7.5M33 11h5.5v3.5c0 4.3-2.4 7-6.4 7.5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
                        <path d="M24 27v6m-7 7h14m-11 0c0-4 1.7-7 4-7s4 3 4 7" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
            </div>

            <div class="betly-won-badge">
                <i data-lucide="check-circle-2" style="width:12px;height:12px"></i>
                Winning slip
            </div>
            <h2 id="slip-celebration-title" class="betly-won-title">Slip won!</h2>
            <p class="betly-won-subtitle">
                Every selection on your {{ $slip->bookmaker?->name ?? 'bookmaker' }} slip landed.
            </p>
        </div>

        <div class="betly-won-body">
            @if ($slip->selections->isNotEmpty())
                <div class="betly-won-picks">
                    @foreach ($slip->selections->take(2) as $selection)
                        <div class="betly-won-pick">
                            <span class="betly-won-tick">
                                <i data-lucide="check" style="width:14px;height:14px"></i>
                            </span>
                            <div class="betly-won-pick-main">
                                <p class="betly-won-pick-fixture">{{ $selection->home_team_name }} vs {{ $selection->away_team_name }}</p>
                                <p class="betly-won-pick-outcome">{{ $selection->outcome_label }}</p>
                            </div>
                            @if ($selection->odds)
                                <span class="betly-won-pick-odds">{{ number_format((float) $selection->odds, 2) }}</span>
                            @endif
                        </div>
                    @endforeach
                    @if ($slip->selections->count() > 2)
                        <div class="betly-won-more">+{{ $slip->selections->count() - 2 }} more winning legs</div>
                    @endif
                </div>
            @endif

            <div class="betly-won-stats">
                <div class="betly-won-stat">
                    <p class="betly-won-stat-label">Total odds</p>
                    <p class="betly-won-stat-value">{{ $slip->total_odds ? number_format((float) $slip->total_odds, 2) : '—' }}</p>
                </div>
                <div class="betly-won-stat">
                    <p class="betly-won-stat-label">Legs won</p>
                    <p class="betly-won-stat-value is-green">{{ $slip->selections_count }}/{{ $slip->selections_count }}</p>
                </div>
            </div>

            <div class="betly-won-actions">
                <a href="{{ route('slips.show', $slip->share_token) }}" class="betly-won-primary">
                    <i data-lucide="trophy" style="width:16px;height:16px"></i>
                    View winning slip
                </a>
                <form method="POST" action="{{ route('slips.celebrate', $slip->share_token) }}">
                    @csrf
                    <button type="submit" class="betly-won-secondary">Nice, keep it</button>
                </form>
            </div>
        </div>
    </div>
</div>
