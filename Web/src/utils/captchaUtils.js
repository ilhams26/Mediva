// Karakter kuat tanpa 0/O dan 1/I/L yang sering membingungkan
const CAPTCHA_CHARS = "ACDEFGHJKMNPQRSTUVWXY346789";

export const CAPTCHA_LENGTH = 6;

export function generateCaptchaCode(length = CAPTCHA_LENGTH) {
  const randomValues = new Uint32Array(length);
  if (typeof window !== "undefined" && window.crypto?.getRandomValues) {
    window.crypto.getRandomValues(randomValues);
  } else {
    for (let i = 0; i < length; i++) {
      randomValues[i] = Math.floor(Math.random() * 0xffffffff);
    }
  }

  let result = "";
  for (let i = 0; i < length; i++) {
    result += CAPTCHA_CHARS[randomValues[i] % CAPTCHA_CHARS.length];
  }
  return result;
}
