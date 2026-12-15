import api from "./api";

<<<<<<< HEAD
export const getUsers = async (search = "") => {
  const response = await api.get("/users", {
    params: { search: search.trim() || undefined },
=======
export const getUsers = async (search = "", role = "web") => {
  const response = await api.get("/users", {
    params: {
      search: search.trim() || undefined,
      role: role || "web",
      per_page: 50,
    },
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
  });
  const payload = response.data?.data ?? {};
  return {
    data: payload.data ?? [],
    pagination: payload.pagination ?? null,
  };
};

export const createUser = async (data) => {
  const response = await api.post("/users", data);
  return response.data?.data;
};

export const updateUser = async (id, data) => {
  const response = await api.put(`/users/${id}`, data);
  return response.data?.data;
};

export const deleteUser = async (id) => {
  const response = await api.delete(`/users/${id}`);
  return response.data;
};

export const toggleUserStatus = async (id) => {
  const response = await api.patch(`/users/${id}/status`);
  return response.data?.data;
};
