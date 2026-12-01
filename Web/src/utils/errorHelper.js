const TECHNICAL_ERROR_PATTERN =
  /SQLSTATE|Connection:|pooler\.supabase|insert into\s+|update\s+"|delete from\s+|select\s+.+\s+from\s+|PDOException|QueryException|Stack trace/i;

const GENERIC_VALIDATION_MESSAGES = new Set([
  'Data yang dikirim tidak valid.',
  'The given data was invalid.',
]);

/**
 * Menyaring pesan teknis (SQLSTATE, host DB, query SQL, stack trace)
 * agar tidak pernah tampil ke pengguna akhir.
 */
export function sanitizeErrorMessage(rawMessage, fallbackMessage) {
  if (typeof rawMessage !== 'string') {
    return fallbackMessage;
  }

  const trimmed = rawMessage.trim();
  if (!trimmed || TECHNICAL_ERROR_PATTERN.test(trimmed)) {
    return fallbackMessage;
  }

  return trimmed;
}

/**
 * Mengekstrak pesan error utama dan error per-field (Laravel 422 `errors`)
 * secara aman dari error response Axios.
 *
 * @param {unknown} err
 * @param {string} fallbackMessage
 * @returns {{ message: string, fieldErrors: Record<string, string> }}
 */
export function extractApiError(
  err,
  fallbackMessage = 'Terjadi kesalahan saat memproses permintaan. Silakan coba lagi.'
) {
  const data = err?.response?.data;
  const rawErrors = data?.errors;
  const fieldErrors = {};

  if (rawErrors && typeof rawErrors === 'object' && !Array.isArray(rawErrors)) {
    Object.entries(rawErrors).forEach(([field, messages]) => {
      const first = Array.isArray(messages) ? messages[0] : messages;
      if (typeof first === 'string' && first.trim()) {
        fieldErrors[field] = sanitizeErrorMessage(first, 'Input tidak valid.');
      }
    });
  }

  const firstFieldMessage = Object.values(fieldErrors)[0];
  const rawMessage = typeof data?.message === 'string' ? data.message.trim() : '';

  if (firstFieldMessage && (!rawMessage || GENERIC_VALIDATION_MESSAGES.has(rawMessage))) {
    return {
      message: firstFieldMessage,
      fieldErrors,
    };
  }

  const safeMessage = sanitizeErrorMessage(rawMessage, firstFieldMessage || fallbackMessage);

  return {
    message: safeMessage,
    fieldErrors,
  };
}
