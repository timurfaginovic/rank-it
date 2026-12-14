<?php

require_once __DIR__ . '/AttemptService.php';

class PlayerService extends BaseService
{
    private ChallengeDao $challenges;
    private ChallengeItemDao $items;
    private AttemptDao $attempts;
    private AttemptItemDao $answers;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection ?? Database::getConnection();
        $this->challenges = new ChallengeDao($this->connection);
        $this->items = new ChallengeItemDao($this->connection);
        $this->attempts = new AttemptDao($this->connection);
        $this->dao = $this->attempts;
        $this->answers = new AttemptItemDao($this->connection);
    }

    public function today(): ?array
    {
        return $this->challenges->getPublishedByDate(gmdate('Y-m-d'));
    }

    public function play(int $userId): ?array
    {
        $challenge = $this->today();
        if ($challenge === null) {
            return null;
        }

        $challengeId = (int) $challenge['id'];
        $items = array_column($this->items->getByChallengeId($challengeId), 'item_text');
        if (count($items) !== 5) {
            throw new ServiceException('Today’s challenge is currently unavailable.', 503);
        }
        // Item IDs follow insertion order. Unique published labels are enough to submit a ranking.
        shuffle($items);
        $attempt = $this->attempts->getByUserAndChallenge($userId, $challengeId);
        $challenge['items'] = $items;
        $challenge['attempt_id'] = null;
        $challenge['attempt_in_progress'] = false;
        if ($attempt !== null) {
            $attemptId = (int) $attempt['id'];
            if (count($this->answers->getByAttemptId($attemptId)) === 5) {
                $challenge['attempt_id'] = $attemptId;
            } else {
                $challenge['attempt_in_progress'] = true;
            }
        }
        return $challenge;
    }

    public function submit(int $userId, array $data): array
    {
        $this->fields($data, ['challenge_id', 'ranking'], ['challenge_id', 'ranking']);
        $challengeId = self::positiveId($data['challenge_id']);
        if (!is_array($data['ranking']) || !array_is_list($data['ranking']) || count($data['ranking']) !== 5) {
            throw new ServiceException('Submit all five items in your chosen order.');
        }

        return $this->transaction(function () use ($userId, $challengeId, $data) {
            $challenge = $this->challenges->getByIdForUpdate($challengeId);
            if (!$challenge || $challenge['status'] !== 'Published' || $challenge['challenge_date'] !== gmdate('Y-m-d')) {
                throw new ServiceException('Today’s challenge has changed. Reload Play to continue.', 404);
            }
            $items = $this->items->getByChallengeId($challengeId);
            $labels = array_column($items, 'item_text');
            $ranking = [];
            foreach ($data['ranking'] as $label) {
                $index = array_search($label, $labels, true);
                if ($index === false) {
                    throw new ServiceException('The ranking contains an item that is not in today’s challenge.');
                }
                $ranking[] = (int) $items[$index]['id'];
            }

            $attempt = (new AttemptService($this->connection))->create([
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'ranking' => $ranking,
            ]);
            return $this->result($userId, (int) $attempt['id']);
        });
    }

    public function result(int $userId, int $attemptId): array
    {
        $attempt = $this->attempts->getById($attemptId);
        if (!$attempt) {
            throw new ServiceException('Attempt not found.', 404);
        }
        if ((int) $attempt['user_id'] !== $userId) {
            throw new ServiceException('You can only view your own results.', 403);
        }
        $answers = $this->answers->getByAttemptId($attemptId);
        if (count($answers) !== 5) {
            throw new ServiceException('This attempt has not been completed.', 404);
        }

        $challengeId = (int) $attempt['challenge_id'];
        $items = $this->items->getByChallengeId($challengeId);
        $itemsById = array_column($items, null, 'id');
        $order = [];
        foreach ($answers as $answer) {
            $item = $itemsById[$answer['challenge_item_id']];
            $order[] = [
                'item_text' => $item['item_text'],
                'selected_position' => (int) $answer['selected_position'],
                'correct_position' => (int) $item['correct_position'],
            ];
        }

        return $attempt + [
            'challenge' => $this->challenges->getById($challengeId),
            'order' => $order,
            'correct_order' => array_column($items, 'item_text'),
        ];
    }

    public function leaderboard(string $period): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $date = $today->format('Y-m-d');
        $firstDate = match ($period) {
            'today' => $date,
            'week' => $today->modify('monday this week')->format('Y-m-d'),
            'all' => null,
            default => throw new ServiceException('Choose today, week or all.'),
        };

        $players = $this->attempts->getLeaderboard($firstDate, $date);
        $previousPoints = null;
        $rank = 0;
        foreach ($players as $index => $player) {
            $points = (int) $player['points'];
            if ($points !== $previousPoints) {
                $rank = $index + 1;
            }
            $players[$index]['points'] = $points;
            $players[$index]['rank'] = $rank;
            $previousPoints = $points;
        }
        return $players;
    }

    public function profile(array $user): array
    {
        $userId = (int) $user['id'];
        $history = $this->attempts->getCompletedByUser($userId);
        $rank = null;
        foreach ($this->leaderboard('all') as $player) {
            if ((int) $player['id'] === $userId) {
                $rank = $player['rank'];
                break;
            }
        }

        $completedDates = array_column($history, 'challenge_date');
        $day = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        if (!in_array($day->format('Y-m-d'), $completedDates, true)) {
            $day = $day->modify('-1 day');
        }
        $streak = 0;
        while (in_array($day->format('Y-m-d'), $completedDates, true)) {
            $streak++;
            $day = $day->modify('-1 day');
        }

        return [
            'user' => $user,
            'history' => $history,
            'total_points' => array_sum(array_column($history, 'score')),
            'challenges_completed' => count($history),
            'current_streak' => $streak,
            'all_time_rank' => $rank,
        ];
    }
}
