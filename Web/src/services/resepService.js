import api from './api';

export const getReseps = async (params = {}) => {
  const query = {
    status: params.status || undefined,
    search: params.search?.trim() || undefined,
    page: params.page || 1,
  };

  const response = await api.get('/resep', { params: query });
  const items = Array.isArray(response.data?.data) ? response.data.data : [];
  const meta = response.data?.meta ?? null;

  return {
    items,
    pagination: meta
      ? {
          current_page: meta.current_page,
          last_page: meta.last_page,
          per_page: meta.per_page,
          total: meta.total,
        }
      : null,
  };
};

export const validateResep = async (id, status) => {
  const response = await api.post(`/resep/${id}/validate`, { status });
  return response.data?.data ?? response.data;
};

export const fetchResepPhotoBlob = async (id, { signal } = {}) => {
  const response = await api.get(`/resep/${id}/foto`, {
    responseType: 'blob',
    signal,
    headers: {
      Accept: 'image/jpeg, image/png, */*',
    },
  });
  return response.data;
};
