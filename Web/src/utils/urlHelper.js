const ALLOWED_IMAGE_MIME = ['image/jpeg', 'image/png'];
const ALLOWED_IMAGE_EXT = /\.(jpg|jpeg|png)$/i;
const MAX_IMAGE_BYTES = 2 * 2048 * 2048; // 4 MB

/**
 * Mengubah path relatif storage (`storage/obat/...`, `storage/resep/...`)
 * menjadi URL lengkap berdasarkan origin API aktif.
 */
export function resolveStorageUrl(raw) {
  if (!raw || typeof raw !== 'string') return '';
  const trimmed = raw.trim();
  if (!trimmed) return '';

  if (/^(https?:\/\/|data:image\/|blob:)/i.test(trimmed)) {
    return trimmed;
  }

  const apiBase =
    import.meta.env.VITE_API_URL ||
    import.meta.env.VITE_API_BASE_URL ||
    'http://localhost:8000/api';
  const origin = apiBase.replace(/\/api\/?$/, '');

  return `${origin}/${trimmed.replace(/^\/+/, '')}`;
}

/**
 * Validasi file gambar di sisi client sebelum diunggah ke backend:
 * - Hanya format JPG, JPEG, atau PNG
 * - Ukuran maksimal 2 MB
 * Mengembalikan pesan error atau `null` jika valid.
 */
export function validateImageFile(file) {
  if (!file) return null;

  const isFileObject = typeof File !== 'undefined' && file instanceof File;
  if (!isFileObject) {
    return 'File gambar tidak valid.';
  }

  const mimeValid = file.type ? ALLOWED_IMAGE_MIME.includes(file.type.toLowerCase()) : false;
  const extValid = ALLOWED_IMAGE_EXT.test(file.name || '');

  if (!mimeValid || !extValid) {
    return 'Format gambar hanya boleh JPG, JPEG, atau PNG.';
  }

  if (file.size > MAX_IMAGE_BYTES) {
    return 'Ukuran gambar maksimal 2 MB.';
  }

  return null;
}
