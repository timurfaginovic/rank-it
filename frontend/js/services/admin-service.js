const AdminService = {
  list(entity) {
    return RestClient.get(`/${entity}`);
  },

  get(entity, id) {
    return RestClient.get(`/${entity}/${id}`);
  },

  save(entity, id, record) {
    return id ? RestClient.patch(`/${entity}/${id}`, record) : RestClient.post(`/${entity}`, record);
  },

  delete(entity, id) {
    return RestClient.delete(`/${entity}/${id}`);
  },

  populationDraft(year) {
    return RestClient.post('/external/population-draft', { year });
  }
};
