const Auth = {
  storageKey: 'rank-it.jwt',
  user: null,

  getToken() {
    return localStorage.getItem(this.storageKey);
  },

  save(session) {
    localStorage.setItem(this.storageKey, session.token);
    this.user = session.user;
  },

  clear() {
    localStorage.removeItem(this.storageKey);
    this.user = null;
  },

  async restore() {
    if (this.getToken()) {
      this.user = await RestClient.get('/auth/me');
    }
  }
};
