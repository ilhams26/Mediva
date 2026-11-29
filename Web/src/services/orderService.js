import api from './api';

export const getOrders = async (params = {}) => {
  const query = {
    status: params.status || undefined,
    order_source: params.order_source || undefined,
    search: params.search?.trim() || undefined,
    page: params.page || 1,
    per_page: params.per_page || 15,
  };

  const response = await api.get('/orders', { params: query });
  const items = Array.isArray(response.data?.data) ? response.data.data : [];
  const pagination = response.data?.pagination ?? null;

  return { items, pagination };
};

export const getOrderById = async (id) => {
  const response = await api.get(`/orders/${id}`);
  return response.data?.data ?? response.data;
};

export const updateOrderStatus = async (id, status) => {
  const response = await api.patch(`/orders/${id}/status`, { status });
  return response.data?.data ?? response.data;
};

export const confirmOrderPayment = async (id) => {
  const response = await api.post(`/orders/${id}/confirm-payment`);
  return response.data?.data ?? response.data;
};

export const cancelOrder = async (id) => {
  const response = await api.post(`/orders/${id}/cancel`);
  return response.data?.data ?? response.data;
};
