import { useState } from 'react';
import { PhotoIcon } from '@heroicons/react/24/outline';
import { resolveStorageUrl } from '../utils/urlHelper';

/**
 * Thumbnail gambar obat 36x36 px dengan fallback ikon bersih jika belum ada foto atau gagal dimuat.
 */
export function MedicineThumbnail({ src, alt }) {
  const [failedSrc, setFailedSrc] = useState('');
  const resolved = resolveStorageUrl(src);
  const showImage = Boolean(resolved) && failedSrc !== resolved;

  if (!showImage) {
    return (
      <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-mediva-border-soft bg-slate-50 text-slate-400">
        <PhotoIcon className="h-4 w-4" aria-hidden="true" />
      </span>
    );
  }

  return (
    <img
      src={resolved}
      alt={alt || 'Foto obat'}
      onError={() => setFailedSrc(resolved)}
      className="h-9 w-9 shrink-0 rounded-lg border border-mediva-border-soft bg-white object-cover"
    />
  );
}
