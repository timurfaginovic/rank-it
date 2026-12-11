<?php

require_once __DIR__ . '/BaseDao.php';

class AttemptDao extends BaseDao
{
    public function __construct(?PDO $connection = null)
    {
        parent::__construct('attempts', ['user_id', 'challenge_id', 'score', 'completed_at'], $connection);
    }

    protected function validateReferences(array $data, ?int $id = null): void
    {
        if ($id === null) {
            return;
        }
        $statement = $this->connection->prepare('SELECT COUNT(*) FROM attempt_items ai JOIN challenge_items ci ON ci.id = ai.challenge_item_id WHERE ai.attempt_id = :id AND ci.challenge_id <> :challenge_id');
        $statement->execute(['id' => $id, 'challenge_id' => $data['challenge_id']]);
        if ($statement->fetchColumn() > 0) {
            throw new InvalidArgumentException('The existing answers belong to another challenge.');
        }
    }

    public function getByChallengeId(int $id): array
    {
        $statement = $this->connection->prepare('SELECT * FROM attempts WHERE challenge_id = :id ORDER BY id');
        $statement->execute(['id' => $id]);
        return $statement->fetchAll();
    }

    public function getByUserAndChallenge(int $userId, int $challengeId): ?array
    {
        $statement = $this->connection->prepare('SELECT * FROM attempts WHERE user_id = :user_id AND challenge_id = :challenge_id');
        $statement->execute(['user_id' => $userId, 'challenge_id' => $challengeId]);
        return $statement->fetch() ?: null;
    }

    public function getAllWithAnswerCount(): array
    {
        $statement = $this->connection->prepare(
            'SELECT a.*, (SELECT COUNT(*) FROM attempt_items ai WHERE ai.attempt_id = a.id) AS answer_count
             FROM attempts a ORDER BY a.id'
        );
        $statement->execute();
        return $statement->fetchAll();
    }

    public function getCompletedByUser(int $userId): array
    {
        $statement = $this->connection->prepare(
            'SELECT a.id, a.challenge_id, a.score, a.completed_at, c.title, c.challenge_date
             FROM attempts a JOIN challenges c ON c.id = a.challenge_id
             WHERE a.user_id = :user_id AND c.challenge_date <= :today
               AND (SELECT COUNT(*) FROM attempt_items ai WHERE ai.attempt_id = a.id) = 5
             ORDER BY c.challenge_date DESC, a.id DESC'
        );
        $statement->execute(['user_id' => $userId, 'today' => gmdate('Y-m-d')]);
        return $statement->fetchAll();
    }

    public function getLeaderboard(?string $firstDate, string $today): array
    {
        $sql = 'SELECT u.id, u.name, SUM(a.score) AS points
                FROM attempts a
                JOIN users u ON u.id = a.user_id
                JOIN challenges c ON c.id = a.challenge_id
                WHERE c.challenge_date <= :today
                  AND (SELECT COUNT(*) FROM attempt_items ai WHERE ai.attempt_id = a.id) = 5';
        $params = ['today' => $today];
        if ($firstDate !== null) {
            $sql .= ' AND c.challenge_date >= :first_date';
            $params['first_date'] = $firstDate;
        }
        $sql .= ' GROUP BY u.id, u.name ORDER BY points DESC, u.id';
        $statement = $this->connection->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function getByIdForUpdate(int $id): ?array
    {
        $statement = $this->connection->prepare('SELECT * FROM attempts WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }
}
