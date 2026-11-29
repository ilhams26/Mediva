import { useState, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { EyeIcon, EyeSlashIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import logo from '../assets/logo.png';
import { Login3DBackground } from '../components/Login3DBackground';
import { Alert } from '../components/Alert';
import { Button } from '../components/Button';
import { Modal } from '../components/Modal';

export function RoleSelector() {
  const navigate = useNavigate();
  const { login, logout } = useAuth();
  const stageRef = useRef(null);
  const cardRef = useRef(null);

  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);
  const [lookDown, setLookDown] = useState(0);
  const [eyesClosed, setEyesClosed] = useState(false);
  const [showForgotModal, setShowForgotModal] = useState(false);

  const prefersReducedMotion =
    typeof window !== 'undefined' &&
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

  const handlePointerMove = (e) => {
    if (prefersReducedMotion || !cardRef.current) return;
    const rect = cardRef.current.getBoundingClientRect();
    const x = e.clientX - rect.left - rect.width / 2;
    const y = e.clientY - rect.top - rect.height / 2;
    const rotateX = -(y / rect.height) * 5;
    const rotateY = (x / rect.width) * 5;
    cardRef.current.style.transform = `perspective(1000px) rotateX(${rotateX}deg) rotateY(${rotateY}deg)`;
  };

  const handlePointerLeave = () => {
    if (!cardRef.current) return;
    cardRef.current.style.transform =
      'perspective(1000px) rotateX(0deg) rotateY(0deg)';
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    setLoading(true);
    try {
      const result = await login(username.trim(), password);
      const role = result?.data?.user?.role;
      if (role === 'pembeli') {
        await logout();
        setError(
          'Akun pembeli hanya dapat mengakses aplikasi mobile Mediva, bukan portal Web Admin/Staf.'
        );
        return;
      }
      navigate('/');
    } catch (err) {
      let msg;
      if (!err?.response) {
        msg =
          'Tidak dapat terhubung ke server backend. Pastikan server berjalan.';
      } else {
        msg =
          err.response.data?.errors?.login_id?.[0] ??
          err.response.data?.message ??
          'Login gagal. Periksa username dan password.';
      }
      setError(msg);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="login-radial-bg relative flex min-h-screen w-full flex-col items-center justify-end overflow-y-auto px-4 pb-8 pt-40 sm:pb-12 sm:pt-48">
      <Login3DBackground
        stageRef={stageRef}
        lookDown={lookDown}
        eyesClosed={eyesClosed}
      />

      <div
        ref={stageRef}
        className="relative z-10 w-full max-w-[400px]"
        onPointerMove={handlePointerMove}
        onPointerLeave={handlePointerLeave}
      >
        <div
          ref={cardRef}
          className="relative overflow-hidden rounded-mediva-2xl border border-white/85 bg-white/90 p-6 shadow-mediva-login backdrop-blur-xl transition-transform duration-200 ease-out sm:p-7"
        >
          {!prefersReducedMotion && (
            <div className="pointer-events-none absolute -inset-y-0 -left-full w-2/3 -skew-x-12 bg-gradient-to-r from-transparent via-white/60 to-transparent animate-card-shimmer" />
          )}

          <div className="mb-2 flex justify-center">
            <img
              src={logo}
              alt="Mediva Logo"
              className="h-12 w-auto drop-shadow-sm"
            />
          </div>

          <div className="mb-5 text-center">
            <h1 className="text-sm font-bold tracking-wide text-mediva-text uppercase">
              Portal Web Mediva
            </h1>
            <p className="mt-1 text-xs text-mediva-muted">
              Smart Medicine Platform — Masuk sebagai Admin atau Staf
            </p>
          </div>

          {error && (
            <Alert variant="error" className="mb-4" onDismiss={() => setError('')}>
              {error}
            </Alert>
          )}

          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label
                htmlFor="login-username"
                className="mb-1.5 block text-xs font-semibold text-mediva-text"
              >
                Username atau Nomor HP
              </label>
              <input
                id="login-username"
                type="text"
                value={username}
                onChange={(e) => setUsername(e.target.value)}
                onFocus={() => setLookDown(0.3)}
                onBlur={() => setLookDown(0)}
                placeholder="Masukkan username"
                autoComplete="username"
                className="h-11 w-full rounded-mediva-md border border-mediva-border-soft bg-white px-3.5 text-sm text-mediva-text placeholder:text-mediva-muted/70 shadow-sm outline-none transition focus:border-mediva-primary focus:ring-2 focus:ring-mediva-primary/20"
                required
                autoFocus
              />
            </div>

            <div>
              <label
                htmlFor="login-password"
                className="mb-1.5 block text-xs font-semibold text-mediva-text"
              >
                Password
              </label>
              <div className="relative">
                <input
                  id="login-password"
                  type={showPassword ? 'text' : 'password'}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  onFocus={() => setEyesClosed(true)}
                  onBlur={() => setEyesClosed(false)}
                  placeholder="Masukkan password"
                  autoComplete="current-password"
                  className="h-11 w-full rounded-mediva-md border border-mediva-border-soft bg-white pl-3.5 pr-10 text-sm text-mediva-text placeholder:text-mediva-muted/70 shadow-sm outline-none transition focus:border-mediva-primary focus:ring-2 focus:ring-mediva-primary/20"
                  required
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((prev) => !prev)}
                  aria-label={
                    showPassword ? 'Sembunyikan password' : 'Tampilkan password'
                  }
                  className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-mediva-xs p-1.5 text-mediva-muted transition-colors hover:bg-mediva-page hover:text-mediva-text"
                >
                  {showPassword ? (
                    <EyeSlashIcon className="h-4 w-4" aria-hidden="true" />
                  ) : (
                    <EyeIcon className="h-4 w-4" aria-hidden="true" />
                  )}
                </button>
              </div>
            </div>

            <Button
              type="submit"
              size="lg"
              loading={loading}
              className="mt-1 w-full rounded-mediva-md shadow-mediva-cta"
            >
              {loading ? 'Memverifikasi...' : 'Masuk ke Sistem'}
            </Button>
          </form>

          <div className="mt-5 flex items-center justify-between border-t border-mediva-border-soft pt-3.5 text-xs">
            <span className="font-medium text-mediva-muted">Mediva Web v1.0</span>
            <button
              type="button"
              onClick={() => setShowForgotModal(true)}
              className="font-semibold text-mediva-primary transition-colors hover:text-mediva-primary-hover hover:underline"
            >
              Lupa Password?
            </button>
          </div>
        </div>
      </div>

      <Modal
        isOpen={showForgotModal}
        onClose={() => setShowForgotModal(false)}
        title="Bantuan Reset Password"
        size="sm"
        footer={
          <Button onClick={() => setShowForgotModal(false)}>Mengerti</Button>
        }
      >
        <p className="text-sm leading-relaxed text-mediva-muted">
          Untuk akun internal Admin atau Staf, silakan hubungi Administrator
          sistem melalui menu <strong className="text-mediva-text">Kelola Pengguna</strong>{' '}
          agar kata sandi Anda dapat diperbarui secara aman.
        </p>
      </Modal>
    </div>
  );
}
