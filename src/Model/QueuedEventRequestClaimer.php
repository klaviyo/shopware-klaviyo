<?php declare(strict_types=1);

namespace Klaviyo\Integration\Model;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Retry bookkeeping for queued "Added to Cart" / "Started Checkout" requests.
 *
 * claim() reserves due requests for a sync job, startAttempt() counts the attempt right before
 * sending and keeps the requests reserved while the job runs, scheduleRetry() sets the wait of the
 * requests that failed, purge() deletes requests that are too old or out of attempts. A sent
 * request is deleted by the sync job.
 */
class QueuedEventRequestClaimer
{
    public const MAX_ATTEMPTS = 5;
    public const MAX_AGE_HOURS = 24;

    /**
     * How long a request stays reserved for its sync job, both after claiming and while it is being sent.
     * Must be longer than the slowest possible sync job.
     */
    private const CLAIM_LEASE_MINUTES = 60;

    /**
     * Minutes to wait after the 1st, 2nd, ... failed attempt. The last attempt has no wait.
     */
    private const WAIT_MINUTES_AFTER_ATTEMPT = [10, 30, 120, 360];
    private const PURGE_LIMIT = 500;

    private const TABLES = [
        'klaviyo_job_cart_request',
        'klaviyo_job_started_checkout_request',
    ];

    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * Reserves up to $limit due requests, oldest first. Does not use up an attempt.
     *
     * @param string[] $channelIds hex sales channel IDs
     *
     * @return string[]
     */
    public function claim(string $table, array $channelIds, int $limit): array
    {
        $this->assertTable($table);

        if (empty($channelIds)) {
            return [];
        }

        $now = $this->now();

        $ids = $this->connection->transactional(function (Connection $connection) use ($table, $channelIds, $limit, $now): array {
            $ids = $connection->fetchFirstColumn(
                \sprintf(
                    'SELECT `id` FROM `%s`
                     WHERE `sales_channel_id` IN (:channelIds)
                       AND `attempts` < :maxAttempts
                       AND `created_at` >= :maxAge
                       AND (`next_attempt_at` IS NULL OR `next_attempt_at` <= :now)
                     ORDER BY `created_at` ASC
                     LIMIT %d
                     FOR UPDATE',
                    $table,
                    $limit
                ),
                [
                    'channelIds' => Uuid::fromHexToBytesList($channelIds),
                    'maxAttempts' => self::MAX_ATTEMPTS,
                    'maxAge' => $this->format($this->maxAgeThreshold($now)),
                    'now' => $this->format($now),
                ],
                ['channelIds' => ArrayParameterType::BINARY]
            );

            if (!empty($ids)) {
                $connection->executeStatement(
                    \sprintf('UPDATE `%s` SET `next_attempt_at` = :lease WHERE `id` IN (:ids)', $table),
                    [
                        'lease' => $this->format($now->modify(\sprintf('+%d minutes', self::CLAIM_LEASE_MINUTES))),
                        'ids' => $ids,
                    ],
                    ['ids' => ArrayParameterType::BINARY]
                );
            }

            return $ids;
        });

        return $this->toHex($ids);
    }

    /**
     * Counts an attempt for the given requests, keeps them reserved for the running sync job and
     * returns the IDs that may be sent now. The job must call scheduleRetry() for the ones that failed.
     *
     * @param string[] $requestIds hex IDs
     *
     * @return string[]
     */
    public function startAttempt(string $table, array $requestIds): array
    {
        $this->assertTable($table);

        if (empty($requestIds)) {
            return [];
        }

        $now = $this->now();

        $ids = $this->connection->transactional(function (Connection $connection) use ($table, $requestIds, $now): array {
            $ids = $connection->fetchFirstColumn(
                \sprintf(
                    'SELECT `id` FROM `%s`
                     WHERE `id` IN (:ids)
                       AND `attempts` < :maxAttempts
                       AND `created_at` >= :maxAge
                     FOR UPDATE',
                    $table
                ),
                [
                    'ids' => Uuid::fromHexToBytesList($requestIds),
                    'maxAttempts' => self::MAX_ATTEMPTS,
                    'maxAge' => $this->format($this->maxAgeThreshold($now)),
                ],
                ['ids' => ArrayParameterType::BINARY]
            );

            if (empty($ids)) {
                return [];
            }

            $connection->executeStatement(
                \sprintf(
                    'UPDATE `%s` SET `next_attempt_at` = :lease, `attempts` = `attempts` + 1 WHERE `id` IN (:ids)',
                    $table
                ),
                [
                    'lease' => $this->format($now->modify(\sprintf('+%d minutes', self::CLAIM_LEASE_MINUTES))),
                    'ids' => $ids,
                ],
                ['ids' => ArrayParameterType::BINARY]
            );

            return $ids;
        });

        return $this->toHex($ids);
    }

    /**
     * Ends the reservation of requests that failed: the wait before the next attempt starts now.
     * A request that is out of attempts gets no wait, so the next purge() drops it.
     *
     * @param string[] $requestIds hex IDs
     */
    public function scheduleRetry(string $table, array $requestIds): void
    {
        $this->assertTable($table);

        if (empty($requestIds)) {
            return;
        }

        $now = $this->now();
        $waitCases = '';
        $params = [
            'ids' => Uuid::fromHexToBytesList(\array_values(\array_unique($requestIds))),
            'now' => $this->format($now),
        ];

        // `attempts` already includes the attempt that just failed.
        foreach (self::WAIT_MINUTES_AFTER_ATTEMPT as $index => $minutes) {
            $waitCases .= \sprintf(' WHEN %d THEN :wait%d', $index + 1, $index);
            $params['wait' . $index] = $this->format($now->modify(\sprintf('+%d minutes', $minutes)));
        }

        $this->connection->executeStatement(
            \sprintf(
                'UPDATE `%s` SET `next_attempt_at` = CASE `attempts`%s ELSE :now END WHERE `id` IN (:ids)',
                $table,
                $waitCases
            ),
            $params,
            ['ids' => ArrayParameterType::BINARY]
        );
    }

    /**
     * Deletes requests that are too old or out of attempts. Returns the number deleted.
     */
    public function purge(string $table): int
    {
        $this->assertTable($table);
        $now = $this->now();

        return (int) $this->connection->executeStatement(
            \sprintf(
                'DELETE FROM `%s`
                 WHERE `created_at` < :maxAge
                    OR (`attempts` >= :maxAttempts AND (`next_attempt_at` IS NULL OR `next_attempt_at` <= :now))
                 LIMIT %d',
                $table,
                self::PURGE_LIMIT
            ),
            [
                'maxAge' => $this->format($this->maxAgeThreshold($now)),
                'maxAttempts' => self::MAX_ATTEMPTS,
                'now' => $this->format($now),
            ]
        );
    }

    private function assertTable(string $table): void
    {
        if (!\in_array($table, self::TABLES, true)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a queued request table', $table));
        }
    }

    /**
     * @param string[] $binaryIds
     *
     * @return string[]
     */
    private function toHex(array $binaryIds): array
    {
        return \array_map(static fn (string $id): string => Uuid::fromBytesToHex($id), $binaryIds);
    }

    private function maxAgeThreshold(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d hours', self::MAX_AGE_HOURS));
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private function format(\DateTimeImmutable $dateTime): string
    {
        return $dateTime->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
