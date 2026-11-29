const CART_KEY = "mediva_cashier_cart";

export const getCart = () => {
  try {
    const cart = JSON.parse(localStorage.getItem(CART_KEY));
    return Array.isArray(cart) ? cart : [];
  } catch {
    return [];
  }
};

export const saveCart = (cart) => {
  localStorage.setItem(CART_KEY, JSON.stringify(cart));
};

export const addToCart = (medicine, quantity = 1) => {
  const cart = getCart();

  const medicineId = medicine.id ?? medicine.obat_id;
  const stok = Number(medicine.stok ?? medicine.stok_total ?? medicine.stock ?? 0);
  const harga = Number(medicine.harga ?? medicine.price ?? 0);
  const qty = Number(quantity);

  if (!medicineId || !Number.isInteger(qty) || qty < 1) {
    throw new Error("Data obat atau jumlah tidak valid.");
  }

  const existing = cart.find((item) => String(item.obat_id) === String(medicineId));
  const totalQty = (existing?.qty ?? 0) + qty;

  if (totalQty > stok) {
    throw new Error("Jumlah obat melebihi stok yang tersedia.");
  }

  if (existing) {
    existing.qty = totalQty;
    existing.stok = stok;
    existing.harga = harga;
  } else {
    cart.push({
      obat_id: medicineId,
      nama: medicine.nama ?? medicine.name,
      harga,
      qty,
      stok,
      jenis: medicine.jenis ?? "biasa",
    });
  }

  saveCart(cart);
  return cart;
};

export const updateCartQuantity = (id, quantity) => {
  const cart = getCart();

  const updated = cart.map((item) =>
    String(item.obat_id) === String(id)
      ? { ...item, qty: Math.max(1, Number(quantity)) }
      : item
  );

  saveCart(updated);
  return updated;
};

export const removeFromCart = (id) => {
  const updated = getCart().filter((item) => String(item.obat_id) !== String(id));
  saveCart(updated);
  return updated;
};

export const clearCart = () => {
  localStorage.removeItem(CART_KEY);
};

export const getCartTotal = (cart) => {
  return cart.reduce(
    (total, item) => total + Number(item.harga) * Number(item.qty),
    0
  );
};
