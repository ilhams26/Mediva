import { useEffect, useRef, useState } from "react";
import { ArrowPathIcon, ShieldCheckIcon } from "@heroicons/react/24/outline";
import { CAPTCHA_LENGTH } from "../utils/captchaUtils";

const CANVAS_WIDTH = 154;
const CANVAS_HEIGHT = 36;

const CHAR_FONTS = [
  "Georgia, serif",
  "'Courier New', monospace",
  "Arial, sans-serif",
  "Verdana, sans-serif",
  "'Trebuchet MS', sans-serif",
];

const CHAR_COLORS = [
  "#0f172a",
  "#1e3a8a",
  "#1d4ed8",
  "#0c4a6e",
  "#1e293b",
  "#155e75",
];

function randomBetween(min, max) {
  return min + Math.random() * (max - min);
}

function drawCaptchaCanvas(canvas, code) {
  if (!canvas || !code) return;
  const ctx = canvas.getContext("2d");
  if (!ctx) return;

  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  const wPx = CANVAS_WIDTH * dpr;
  const hPx = CANVAS_HEIGHT * dpr;
  canvas.width = wPx;
  canvas.height = hPx;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

  // 1. Latar belakang gradien multi-warna & bercak noise agar segmentasi warna gagal
  const bg = ctx.createLinearGradient(
    randomBetween(0, 30),
    0,
    CANVAS_WIDTH,
    CANVAS_HEIGHT
  );
  bg.addColorStop(0, "#dbeafe");
  bg.addColorStop(0.35, "#eff6ff");
  bg.addColorStop(0.7, "#e0f2fe");
  bg.addColorStop(1, "#cbd5e1");
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);

  for (let i = 0; i < 8; i++) {
    ctx.fillStyle =
      i % 2 === 0 ? "rgba(59, 130, 246, 0.14)" : "rgba(15, 23, 42, 0.08)";
    ctx.beginPath();
    ctx.ellipse(
      randomBetween(0, CANVAS_WIDTH),
      randomBetween(0, CANVAS_HEIGHT),
      randomBetween(12, 28),
      randomBetween(6, 14),
      randomBetween(0, Math.PI),
      0,
      Math.PI * 2
    );
    ctx.fill();
  }

  // Jaring gelombang halus di latar belakang
  ctx.strokeStyle = "rgba(30, 64, 175, 0.18)";
  ctx.lineWidth = 0.9;
  for (let x = -CANVAS_HEIGHT; x < CANVAS_WIDTH + CANVAS_HEIGHT; x += 9) {
    ctx.beginPath();
    ctx.moveTo(x, 0);
    ctx.lineTo(x + CANVAS_HEIGHT * 0.75, CANVAS_HEIGHT);
    ctx.stroke();

    ctx.beginPath();
    ctx.moveTo(x + CANVAS_HEIGHT * 0.75, 0);
    ctx.lineTo(x, CANVAS_HEIGHT);
    ctx.stroke();
  }

  // 2. Gambar karakter pada offscreen canvas sebelum didistorsi gelombang
  const textCanvas = document.createElement("canvas");
  textCanvas.width = wPx;
  textCanvas.height = hPx;
  const tCtx = textCanvas.getContext("2d");

  if (tCtx) {
    tCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
    const paddingX = 10;
    const stepX = (CANVAS_WIDTH - paddingX * 2) / code.length;

    for (let i = 0; i < code.length; i++) {
      const ch = code[i];
      const fontSize = Math.round(randomBetween(18, 22));
      const fontFamily =
        CHAR_FONTS[Math.floor(Math.random() * CHAR_FONTS.length)];
      const angle = randomBetween(-0.36, 0.36);
      const skewX = randomBetween(-0.32, 0.32);
      const skewY = randomBetween(-0.14, 0.14);
      const x = paddingX + stepX * i + stepX * 0.5 + randomBetween(-2.8, 2.8);
      const y = CANVAS_HEIGHT / 2 + randomBetween(-3.2, 3.2);
      const color = CHAR_COLORS[Math.floor(Math.random() * CHAR_COLORS.length)];

      tCtx.save();
      tCtx.translate(x, y);
      tCtx.rotate(angle);
      tCtx.transform(1, skewY, skewX, 1, 0, 0);
      tCtx.font = `800 ${fontSize}px ${fontFamily}`;
      tCtx.textAlign = "center";
      tCtx.textBaseline = "middle";
      tCtx.shadowColor = "rgba(15, 23, 42, 0.25)";
      tCtx.shadowBlur = 1.4;
      tCtx.shadowOffsetX = randomBetween(-1.2, 1.2);
      tCtx.shadowOffsetY = randomBetween(-1.2, 1.2);

      // Campuran huruf solid & berongga (stroke) untuk memecah deteksi pola bot
      if (i % 3 === 1 && Math.random() > 0.35) {
        tCtx.fillStyle = "rgba(255, 255, 255, 0.45)";
        tCtx.fillText(ch, 0, 0);
        tCtx.lineWidth = 1.5;
        tCtx.strokeStyle = color;
        tCtx.strokeText(ch, 0, 0);
      } else {
        tCtx.fillStyle = color;
        tCtx.fillText(ch, 0, 0);
        if (i % 2 === 0) {
          tCtx.lineWidth = 0.7;
          tCtx.strokeStyle = "rgba(255, 255, 255, 0.5)";
          tCtx.strokeText(ch, 0, 0);
        }
      }
      tCtx.restore();
    }

    // 3. Terapkan distorsi gelombang sinusoidal 2-arah (vertikal + horizontal)
    const waveCanvas = document.createElement("canvas");
    waveCanvas.width = wPx;
    waveCanvas.height = hPx;
    const wCtx = waveCanvas.getContext("2d");

    const phase1 = randomBetween(0, Math.PI * 2);
    const freq1 = randomBetween(0.055, 0.085);
    const amp1 = randomBetween(1.8, 2.6) * dpr;

    const phase2 = randomBetween(0, Math.PI * 2);
    const freq2 = randomBetween(0.09, 0.14);
    const amp2 = randomBetween(1.4, 2.2) * dpr;

    if (wCtx) {
      const slice = Math.max(1, Math.round(dpr));
      for (let x = 0; x < wPx; x += slice) {
        const dy = Math.sin((x / dpr) * freq1 + phase1) * amp1;
        wCtx.drawImage(textCanvas, x, 0, slice, hPx, x, dy, slice, hPx);
      }

      ctx.save();
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      for (let y = 0; y < hPx; y += slice) {
        const dx = Math.sin((y / dpr) * freq2 + phase2) * amp2;
        ctx.drawImage(waveCanvas, 0, y, wPx, slice, dx, y, wPx, slice);
      }
      ctx.restore();
    }
  }

  // 4. Garis lengkung pengganggu berwarna senada dengan tinta karakter di lapisan depan
  for (let i = 0; i < 4; i++) {
    ctx.strokeStyle =
      i % 2 === 0
        ? "rgba(15, 23, 42, 0.34)"
        : i % 3 === 0
        ? "rgba(29, 78, 216, 0.36)"
        : "rgba(12, 74, 110, 0.34)";
    ctx.lineWidth = randomBetween(0.9, 1.35);
    ctx.beginPath();
    ctx.moveTo(randomBetween(0, 14), randomBetween(3, CANVAS_HEIGHT - 3));
    ctx.bezierCurveTo(
      randomBetween(32, 62),
      randomBetween(2, CANVAS_HEIGHT - 2),
      randomBetween(88, 122),
      randomBetween(2, CANVAS_HEIGHT - 2),
      randomBetween(CANVAS_WIDTH - 14, CANVAS_WIDTH),
      randomBetween(3, CANVAS_HEIGHT - 3)
    );
    ctx.stroke();
  }

  // Coretan garis pendek acak & titik noise depan (gelap + terang untuk memutus kontur)
  for (let i = 0; i < 12; i++) {
    ctx.strokeStyle =
      i % 2 === 0 ? "rgba(15, 23, 42, 0.25)" : "rgba(241, 245, 249, 0.45)";
    ctx.lineWidth = randomBetween(0.8, 1.15);
    const sx = randomBetween(4, CANVAS_WIDTH - 14);
    const sy = randomBetween(4, CANVAS_HEIGHT - 4);
    ctx.beginPath();
    ctx.moveTo(sx, sy);
    ctx.lineTo(sx + randomBetween(5, 13), sy + randomBetween(-6, 6));
    ctx.stroke();
  }

  for (let i = 0; i < 65; i++) {
    ctx.fillStyle =
      i % 3 === 0
        ? "rgba(15, 23, 42, 0.35)"
        : i % 3 === 1
        ? "rgba(30, 64, 175, 0.3)"
        : "rgba(248, 250, 252, 0.65)";
    ctx.beginPath();
    ctx.arc(
      randomBetween(2, CANVAS_WIDTH - 2),
      randomBetween(2, CANVAS_HEIGHT - 2),
      randomBetween(0.6, 1.4),
      0,
      Math.PI * 2
    );
    ctx.fill();
  }
}

export function LoginCaptcha({
  code,
  value,
  onChange,
  onRefresh,
  hasError = false,
  onFocus,
  onBlur,
  inputRef,
}) {
  const canvasRef = useRef(null);
  const [spinning, setSpinning] = useState(false);

  useEffect(() => {
    drawCaptchaCanvas(canvasRef.current, code);
  }, [code]);

  const handleRefresh = () => {
    setSpinning(true);
    onRefresh?.();
    window.setTimeout(() => setSpinning(false), 320);
  };

  return (
    <div>
      <div className="mb-1 flex items-center justify-between">
        <label
          htmlFor="login-captcha-input"
          className="flex items-center gap-1 text-xs font-semibold text-slate-700"
        >
          <ShieldCheckIcon className="h-3.5 w-3.5 text-blue-600" />
          <span>Verifikasi Keamanan</span>
        </label>
        <span className="text-[10px] font-medium text-slate-400">
          Ketik {CAPTCHA_LENGTH} karakter
        </span>
      </div>

      <div className="flex items-center gap-2">
        {/* Gambar Canvas CAPTCHA */}
        <div className="relative shrink-0 overflow-hidden rounded-xl border border-blue-200/80 bg-blue-50 shadow-sm">
          <canvas
            ref={canvasRef}
            width={CANVAS_WIDTH}
            height={CANVAS_HEIGHT}
            onContextMenu={(e) => e.preventDefault()}
            aria-label="Gambar kode CAPTCHA"
            className="block h-[36px] w-[154px] select-none"
          />
        </div>

        {/* Tombol Refresh CAPTCHA */}
        <button
          type="button"
          onClick={handleRefresh}
          title="Muat ulang kode CAPTCHA"
          aria-label="Muat ulang kode CAPTCHA"
          className="flex h-[36px] w-[36px] shrink-0 items-center justify-center rounded-xl border border-blue-100 bg-white/90 text-blue-600 shadow-sm transition hover:border-blue-300 hover:bg-blue-50 active:scale-95"
        >
          <ArrowPathIcon
            className={`h-4 w-4 transition-transform duration-300 ${
              spinning ? "rotate-180" : ""
            }`}
          />
        </button>

        {/* Input Kode CAPTCHA */}
        <input
          id="login-captcha-input"
          ref={inputRef}
          type="text"
          value={value}
          onChange={(e) =>
            onChange(e.target.value.replace(/\s+/g, "").toUpperCase())
          }
          onFocus={onFocus}
          onBlur={onBlur}
          maxLength={CAPTCHA_LENGTH}
          autoComplete="off"
          spellCheck={false}
          placeholder="Kode"
          aria-label="Masukkan kode CAPTCHA"
          className={`h-[36px] min-w-0 flex-1 select-text rounded-xl border bg-white/90 px-2 text-center text-xs font-bold tracking-[0.14em] text-slate-800 uppercase placeholder:font-normal placeholder:tracking-normal placeholder:normal-case placeholder-slate-400 shadow-sm outline-none transition ${
            hasError
              ? "border-red-400 ring-4 ring-red-100 focus:border-red-500 focus:ring-red-100"
              : "border-blue-100 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-100"
          }`}
          required
        />
      </div>
    </div>
  );
}
