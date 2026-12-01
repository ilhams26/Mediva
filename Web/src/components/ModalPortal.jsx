import { createPortal } from 'react-dom';

/**
 * Merender modal langsung ke document.body agar selalu tepat di tengah viewport
 * seluruh layar (tidak terjebak container konten / tidak perlu scroll).
 *
 * - destructive={false} (default): tanpa latar gelap/pudar
 * - destructive={true}: memakai latar gelap hanya untuk tindakan destruktif
 */
export function ModalPortal({ children, destructive = false, onBackdropClick }) {
  if (typeof document === 'undefined') return null;

  return createPortal(
    <div
      className={`fixed inset-0 z-[90] flex items-center justify-center p-4 ${
        destructive ? 'bg-black/50 backdrop-blur-[1px]' : 'bg-transparent'
      }`}
      role="dialog"
      aria-modal="true"
      onClick={(e) => {
        if (e.target === e.currentTarget && onBackdropClick) {
          onBackdropClick();
        }
      }}
    >
      {children}
    </div>,
    document.body
  );
}
