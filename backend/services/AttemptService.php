<?php

require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../dao/AttemptDao.php';
require_once __DIR__ . '/../dao/AttemptItemDao.php';
require_once __DIR__ . '/../dao/ChallengeDao.php';
require_once __DIR__ . '/../dao/ChallengeItemDao.php';
require_once __DIR__ . '/../dao/UserDao.php';

class AttemptService extends BaseService
{
    private AttemptItemDao $answers;
    private ChallengeDao $challenges;
    private ChallengeItemDao $items;
    private UserDao $users;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection ?? Database::getConnection();
        $this->dao = new AttemptDao($this->connection);
        $this->answers = new AttemptItemDao($this->connection);
        $this->challenges = new ChallengeDao($this->connection);
        $this->items = new ChallengeItemDao($this->connection);
        $this->users = new UserDao($this->connection);
    }

    public static function calculateScore(array $items, mixed $ranking): int
    {
        if (!is_array($ranking) || !array_is_list($ranking) || count($ranking) !== 5 || count($items) !== 5) {
            throw new ServiceException('ranking must be an ordered list of five challenge item IDs.');
        }
        foreach ($ranking as $id) {
            self::positiveId($id);
        }
        $expected = array_map('intval', array_column($items, 'id'));
        $selected = $ranking;
        sort($expected);
        sort($selected);
        if ($selected !== $expected) {
            throw new ServiceException('ranking must include every challenge item exactly once.');
        }
        $positions = array_column($items, 'correct_position', 'id');
        $score = 0;
        foreach ($ranking as $index => $id) {
            if ((int) $positions[$id] === $index + 1) {
                $score += 20;
            }
        }
        return $score;
    }

    private function saveAnswers(int $id, array $ranking): void
    {
        foreach ($this->answers->getByAttemptId($id) as $answer) {
            $this->answers->delete((int) $answer['id']);
        }
        foreach ($ranking as $index => $itemId) {
            $this->answers->create(['attempt_id' => $id, 'challenge_item_id' => $itemId, 'selected_position' => $index + 1]);
        }
    }

    public function getAll(): array
    {
        return $this->dao->getAllWithAnswerCount();
    }

    public function create(array $data): array
    {
        $draft = ($data['draft'] ?? null) === true;
        if ($draft) {
            $this->fields($data, ['user_id', 'challenge_id', 'draft'], ['user_id', 'challenge_id', 'draft']);
        } else {
            $this->fields($data, ['user_id', 'challenge_id', 'ranking'], ['user_id', 'challenge_id', 'ranking']);
        }
        $userId = self::positiveId($data['user_id']);
        $challengeId = self::positiveId($data['challenge_id']);

        return $this->transaction(function () use ($userId, $challengeId, $draft, $data) {
            $challenge = $this->challenges->getByIdForUpdate($challengeId);
            if (!$this->users->getById($userId) || !$challenge) {
                throw new ServiceException('User or challenge not found.', 404);
            }
            if (!$draft && $challenge['status'] !== 'Published') {
                throw new ServiceException('Only published challenges accept completed attempts.');
            }
            if ($this->dao->getByUserAndChallenge($userId, $challengeId)) {
                throw new ServiceException('This user already has an attempt for this challenge.');
            }

            $score = $draft ? 0 : self::calculateScore($this->items->getByChallengeId($challengeId), $data['ranking']);
            // The existing schema requires a timestamp. The fifth answer sets the completion time.
            $id = $this->dao->create([
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'score' => $score,
                'completed_at' => gmdate('Y-m-d H:i:s'),
            ]);
            if (!$draft) {
                $this->saveAnswers($id, $data['ranking']);
            }
            return $this->getById($id);
        });
    }

    public function update(int $id, array $data): array
    {
        $this->fields($data, ['ranking'], ['ranking']);
        return $this->transaction(function () use ($id, $data) {
            $record = $this->dao->getByIdForUpdate($id);
            if ($record === null) {
                throw new ServiceException('Record not found.', 404);
            }
            $challenge = $this->challenges->getByIdForUpdate((int) $record['challenge_id']);
            if ($challenge['status'] !== 'Published') {
                throw new ServiceException('Only published challenges accept completed attempts.');
            }
            $score = self::calculateScore($this->items->getByChallengeId((int) $record['challenge_id']), $data['ranking']);
            $changes = ['score' => $score];
            if (count($this->answers->getByAttemptId($id)) < 5) {
                $changes['completed_at'] = gmdate('Y-m-d H:i:s');
            }
            $this->saveAnswers($id, $data['ranking']);
            $this->dao->update($id, $changes);
            return $this->getById($id);
        });
    }
}
