<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} - Mediva</title>
    <style>
        :root {
            --primary: #1565c0;
            --primary-hover: #0d47a1;
            --accent: #42a5f5;
            --bg: #eaf5ff;
            --surface: #ffffff;
            --border: #d6e8fa;
            --text: #0d2f5e;
            --muted: #4a6f9c;
            --success: #0d9488;
            --success-bg: #e6f7f5;
            --warning: #d97706;
            --warning-bg: #fef3c7;
            --error: #dc2626;
            --error-bg: #fee2e2;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }

        .card {
            width: 100%;
            max-width: 460px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 14px 36px rgba(13, 47, 94, 0.08);
        }

        .brand {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--primary);
            margin-bottom: 20px;
        }

        .icon-wrap {
            width: 72px;
            height: 72px;
            border-radius: 999px;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .icon-wrap.success {
            position: relative;
            background: var(--success-bg);
            color: var(--success);
            animation: success-pop 0.5s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }

        .icon-wrap.success::after {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: 999px;
            border: 2px solid var(--success);
            opacity: 0;
            animation: success-ring 0.9s ease-out 0.22s forwards;
            pointer-events: none;
        }

        .checkmark-path {
            stroke-dasharray: 26;
            stroke-dashoffset: 26;
            animation: draw-check 0.45s cubic-bezier(0.65, 0, 0.35, 1) 0.25s forwards;
        }

        @keyframes success-pop {
            0% {
                opacity: 0;
                transform: scale(0.6);
            }
            65% {
                opacity: 1;
                transform: scale(1.08);
            }
            100% {
                opacity: 1;
                transform: scale(1);
            }
        }

        @keyframes success-ring {
            0% {
                opacity: 0.55;
                transform: scale(0.9);
            }
            100% {
                opacity: 0;
                transform: scale(1.48);
            }
        }

        @keyframes draw-check {
            to {
                stroke-dashoffset: 0;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .icon-wrap.success,
            .icon-wrap.success::after,
            .checkmark-path {
                animation: none;
            }

            .icon-wrap.success::after {
                opacity: 0;
            }

            .checkmark-path {
                stroke-dashoffset: 0;
            }
        }

        .icon-wrap.pending {
            background: var(--warning-bg);
            color: var(--warning);
        }

        .icon-wrap.error {
            background: var(--error-bg);
            color: var(--error);
        }

        h1 {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 10px;
            color: var(--text);
        }

        .order-badge {
            display: inline-block;
            margin: 4px 0 16px;
            padding: 6px 14px;
            border-radius: 999px;
            background: #f0f7ff;
            border: 1px solid var(--border);
            font-size: 13px;
            font-weight: 600;
            color: var(--primary);
        }

        .subtitle {
            font-size: 14px;
            line-height: 1.6;
            color: var(--muted);
            margin-bottom: 26px;
        }

        .btn {
            width: 100%;
            border: none;
            border-radius: 12px;
            padding: 13px 18px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            background: var(--primary);
            color: #ffffff;
            transition: background 0.15s ease;
        }

        .btn:hover {
            background: var(--primary-hover);
        }

        .hint {
            margin-top: 14px;
            font-size: 12px;
            color: var(--muted);
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="brand">Mediva Smart Medicine</div>

        <div class="icon-wrap {{ $state }}" aria-hidden="true">
            @if ($state === 'success')
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <path class="checkmark-path" d="M4 12l5 5L20 6" />
                </svg>
            @elseif ($state === 'pending')
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 7v5l3 2" />
                </svg>
            @else
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M15 9l-6 6M9 9l6 6" />
                </svg>
            @endif
        </div>

        <h1>{{ $title }}</h1>

        @if ($orderCode !== '')
            <div class="order-badge">Pesanan: {{ $orderCode }}</div>
        @endif

        <p class="subtitle">{{ $subtitle }}</p>

        <button type="button" class="btn" id="close-tab-btn">
            Tutup Halaman &amp; Kembali ke Mediva
        </button>

        <p class="hint" id="close-hint" hidden></p>
    </main>

    <script>
        (function () {
            var btn = document.getElementById('close-tab-btn');
            var hint = document.getElementById('close-hint');
            if (!btn) return;
            btn.addEventListener('click', function () {
                window.close();
                setTimeout(function () {
                    if (hint) {
                        hint.hidden = false;
                        hint.textContent = 'Jika tab tidak tertutup otomatis, silakan tutup tab ini secara manual dan kembali ke tab/aplikasi Mediva.';
                    }
                }, 250);
            });
        })();
    </script>
</body>
</html>
