const PlayerService = {
  today() {
    return RestClient.get('/player/today');
  },

  play() {
    return RestClient.get('/player/play');
  },

  submitRanking(challengeId, ranking) {
    return RestClient.post('/player/attempts', { challenge_id: challengeId, ranking });
  },

  result(attemptId) {
    return RestClient.get(`/player/attempts/${attemptId}`);
  },

  leaderboard(period) {
    return RestClient.get(`/player/leaderboard/${period}`);
  },

  profile() {
    return RestClient.get('/player/profile');
  }
};
