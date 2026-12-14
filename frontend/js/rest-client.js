const RestClient = {
  async request(method, endpoint, data, options = {}) {
    const headers = { Accept: 'application/json' };
    const token = Auth.getToken();
    if (token) headers.Authorization = 'Bearer ' + token;
    if (data !== undefined) headers['Content-Type'] = 'application/json';

    let response;
    try {
      response = await fetch(API_BASE_URL + endpoint, {
        method,
        headers,
        body: data === undefined ? undefined : JSON.stringify(data)
      });
    } catch {
      throw new Error('Rank It could not reach the backend. Please try again.');
    }

    const result = await response.json().catch(() => null);
    if (!response.ok) this.handleError(response.status, result, options);
    if (!result || !Object.hasOwn(result, 'data')) {
      throw new Error('The backend returned an unreadable response.');
    }
    return result.data;
  },

  get(endpoint) {
    return this.request('GET', endpoint);
  },

  post(endpoint, data, options) {
    return this.request('POST', endpoint, data, options);
  },

  put(endpoint, data) {
    return this.request('PUT', endpoint, data);
  },

  patch(endpoint, data) {
    return this.request('PATCH', endpoint, data);
  },

  delete(endpoint) {
    return this.request('DELETE', endpoint);
  },

  handleError(status, response, options) {
    const messages = {
      400: 'Please check the information you entered.',
      401: 'Please log in to continue.',
      403: 'You do not have permission to do that.',
      404: 'The requested record could not be found.',
      502: 'Population data is unavailable. You can still create a challenge manually.',
      503: 'This service is temporarily unavailable. Please try again.'
    };
    if (status === 401 && options.redirectOnUnauthorized !== false) {
      Auth.clear();
      location.hash = '#/login';
    }
    const error = new Error(response?.error || messages[status] || 'The server could not complete your request.');
    error.status = status;
    throw error;
  }
};
