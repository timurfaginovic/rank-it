const AuthService = {
  register(account) {
    return RestClient.post('/auth/register', account);
  },

  login(credentials) {
    return RestClient.post('/auth/login', credentials, { redirectOnUnauthorized: false });
  },

  currentUser() {
    return RestClient.get('/auth/me');
  }
};
