import { useEffect, useMemo, useRef } from 'react';
import { PhotoIcon, ArrowUpTrayIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { resolveStorageUrl, validateImageFile } from '../utils/urlHelper';

/**
 * Input upload foto obat aman (hanya JPG, JPEG, PNG, maks. 2 MB) dengan preview langsung.
 * Pada mode edit, jika `file` null dan `existingUrl` tersedia, foto lama tetap ditampilkan.
 */
export function MedicinePhotoField({
  file,
  existingUrl = '',
  onChange,
  error = '',
  onError,
  isEdit = false,
}) {
  const inputRef = useRef(null);

  const objectUrl = useMemo(() => {
    if (typeof File !== 'undefined' && file instanceof File) {
      return URL.createObjectURL(file);
    }
    return '';
  }, [file]);

  useEffect(() => {
    return () => {
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
      }
    };
  }, [objectUrl]);

  const previewSrc = objectUrl || resolveStorageUrl(existingUrl);

  const handleFileChange = (e) => {
    const selected = e.target.files?.[0] ?? null;
    if (!selected) return;

    const validationError = validateImageFile(selected);
    if (validationError) {
      e.target.value = '';
      if (onError) onError(validationError);
      return;
    }

    if (onError) onError('');
    onChange(selected);
  };

  const handleClearSelection = () => {
    if (inputRef.current) {
      inputRef.current.value = '';
    }
    if (onError) onError('');
    onChange(null);
  };

  return (
    <div className="md:col-span-2">
      <label className="mb-1.5 block text-xs font-medium text-gray-600">
        {isEdit ? 'Ganti Foto Obat (Opsional)' : 'Foto Obat (Opsional)'}
      </label>

      <div
        className={`flex flex-wrap items-center gap-4 rounded-xl border p-3.5 ${
          error ? 'border-red-300 bg-red-50/30' : 'border-gray-200 bg-slate-50/60'
        }`}
      >
        {previewSrc ? (
          <img
            src={previewSrc}
            alt="Preview foto obat"
            className="h-20 w-20 shrink-0 rounded-xl border border-mediva-border-soft bg-white object-cover shadow-sm"
          />
        ) : (
          <div className="flex h-20 w-20 shrink-0 flex-col items-center justify-center rounded-xl border border-dashed border-gray-300 bg-white text-gray-400">
            <PhotoIcon className="h-7 w-7" aria-hidden="true" />
            <span className="mt-1 text-[10px]">Belum ada</span>
          </div>
        )}

        <div className="min-w-0 flex-1 space-y-2">
          <div className="flex flex-wrap items-center gap-2">
            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-mediva-primary bg-white px-3 py-1.5 text-xs font-semibold text-mediva-primary transition hover:bg-mediva-page">
              <ArrowUpTrayIcon className="h-4 w-4" aria-hidden="true" />
              <span>{file ? 'Ganti Pilihan' : 'Pilih Gambar'}</span>
              <input
                ref={inputRef}
                type="file"
                accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                onChange={handleFileChange}
                className="sr-only"
              />
            </label>

            {file && (
              <button
                type="button"
                onClick={handleClearSelection}
                className="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-600 transition hover:bg-gray-50"
              >
                <XMarkIcon className="h-3.5 w-3.5" aria-hidden="true" />
                <span>{isEdit ? 'Batal Ganti Foto' : 'Hapus Pilihan'}</span>
              </button>
            )}
          </div>

          {file && (
            <p className="truncate text-xs font-medium text-mediva-text">
              File dipilih: {file.name} ({(file.size / 1024).toFixed(0)} KB)
            </p>
          )}

          {error ? (
            <p className="text-xs text-red-600">{error}</p>
          ) : (
            <p className="text-xs text-gray-500">
              {isEdit
                ? 'Kosongkan jika tidak ingin mengubah foto saat ini · Format JPG, JPEG, atau PNG (Maks. 2 MB)'
                : 'Format JPG, JPEG, atau PNG · Ukuran maksimal 2 MB'}
            </p>
          )}
        </div>
      </div>
    </div>
  );
}
