import api from "./api";

export const getMedicineCount = async () => {
    try {
        const response = await api.get('/obat/count');
        return response.data.total;
    } catch (error) {
        console.error("Gagal mengambil jumlah obat:", error);
        throw error;
    }
};

/**
 * Daftar obat (management): GET /api/obat
 * Query params: search, kategori_id, jenis, is_active, page, per_page
 */
export const getObats = async (params = {}) => {
    const response = await api.get("/obat", { params });
    const payload = response.data?.data ?? response.data;
    const rows = Array.isArray(payload) ? payload : payload?.data ?? [];

    const items = rows.map((item) => ({
        ...item,
        id: item.id ?? item.obat_id,
        nama: item.nama ?? item.name,
        kategori: typeof item.kategori === "object" ? item.kategori?.nama : item.kategori,
        harga: Number(item.harga ?? item.price ?? 0),
        stok: Number(item.stok ?? item.stok_total ?? item.stock ?? 0),
        is_active: item.is_active ?? true,
        stok_total: Number(item.stok_total ?? item.stok ?? 0),
        expiring_soon_stock: Number(item.expiring_soon_stock ?? 0),
        expired_stock: Number(item.expired_stock ?? 0),
        nearest_expired_date: item.nearest_expired_date ?? null,
        has_expiring_soon: Boolean(item.has_expiring_soon ?? Number(item.expiring_soon_stock ?? 0) > 0),
        has_expired_stock: Boolean(item.has_expired_stock ?? Number(item.expired_stock ?? 0) > 0),
    }));

    return {
        items,
        pagination: Array.isArray(payload) ? null : payload?.pagination ?? null,
    };
};

/**
 * Detail obat: GET /api/obat/{id}
 */
export const getObatById = async (id) => {
    const response = await api.get(`/obat/${id}`);
    const payload = response.data?.data ?? response.data;
    return payload;
};

const buildObatFormData = (data, isUpdate = false) => {
    const formData = new FormData();

    if (isUpdate) {
        formData.append("_method", "PUT");
    }

    const scalarFields = ["kategori_id", "nama", "deskripsi", "harga", "jenis", "stok_minimum"];
    scalarFields.forEach((key) => {
        if (data[key] !== undefined && data[key] !== null) {
            formData.append(key, String(data[key]));
        }
    });

    if (data.is_active !== undefined) {
        formData.append("is_active", data.is_active ? "1" : "0");
    }

    if (typeof File !== "undefined" && data.foto instanceof File) {
        formData.append("foto", data.foto);
    }

    return formData;
};

const stripUnusedFoto = (data) => {
    const payload = { ...data };
    if (!(typeof File !== "undefined" && payload.foto instanceof File)) {
        delete payload.foto;
    }
    return payload;
};

/**
 * Buat obat: POST /api/obat
 */
export const createObat = async (data) => {
    if (data instanceof FormData) {
        const response = await api.post("/obat", data);
        return response.data?.data ?? response.data;
    }

    if (typeof File !== "undefined" && data?.foto instanceof File) {
        const response = await api.post("/obat", buildObatFormData(data, false));
        return response.data?.data ?? response.data;
    }

    const response = await api.post("/obat", stripUnusedFoto(data));
    return response.data?.data ?? response.data;
};

/**
 * Update obat (termasuk is_active toggle): PUT /api/obat/{id}
 * Jika ada upload gambar baru (File), gunakan POST + _method=PUT agar PHP memproses multipart/form-data.
 * Jika tidak ada file foto baru, field foto tidak dikirim agar gambar lama tetap dipertahankan.
 */
export const updateObat = async (id, data) => {
    if (data instanceof FormData) {
        if (!data.has("_method")) {
            data.append("_method", "PUT");
        }
        const response = await api.post(`/obat/${id}`, data);
        return response.data?.data ?? response.data;
    }

    if (typeof File !== "undefined" && data?.foto instanceof File) {
        const response = await api.post(`/obat/${id}`, buildObatFormData(data, true));
        return response.data?.data ?? response.data;
    }

    const response = await api.put(`/obat/${id}`, stripUnusedFoto(data));
    return response.data?.data ?? response.data;
};

/**
<<<<<<< HEAD
 * Soft delete obat (is_active = false): DELETE /api/obat/{id}
=======
 * Hapus permanen obat: DELETE /api/obat/{id}
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
 */
export const deleteObat = async (id) => {
    const response = await api.delete(`/obat/${id}`);
    return response.data?.data ?? response.data;
};
