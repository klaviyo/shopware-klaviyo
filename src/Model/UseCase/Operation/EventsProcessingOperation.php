<?php

declare(strict_types=1);

namespace Klaviyo\Integration\Model\UseCase\Operation;

use Klaviyo\Integration\Async\Message\EventsProcessingMessage;
use Klaviyo\Integration\Entity\Event\EventEntity;
use Klaviyo\Integration\Entity\CartRequest\CartRequestDefinition;
use Klaviyo\Integration\Entity\StartedCheckoutRequest\StartedCheckoutRequestDefinition;
use Klaviyo\Integration\Model\Channel\GetValidChannels;
use Klaviyo\Integration\Model\QueuedEventRequestClaimer;
use Klaviyo\Integration\Model\UseCase\ScheduleBackgroundJob;
use Klaviyo\Integration\System\Tracking\EventsTrackerInterface;
use Klaviyo\Integration\Od\Scheduler\Model\Job\GeneratingHandlerInterface;
use Klaviyo\Integration\Od\Scheduler\Model\Job\{JobHandlerInterface, JobResult, Message};
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\Common\RepositoryIterator;
use Shopware\Core\Framework\DataAbstractionLayer\{EntityCollection, EntityRepositoryInterface};
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

class EventsProcessingOperation implements JobHandlerInterface, GeneratingHandlerInterface
{
    public const HANDLER_CODE = 'od-klaviyo-events-sync-handler';
    public const REALTIME_SUBSCRIBERS_OPERATION_LABEL = 'real-time-subscribers-sync-operation';

    private const QUEUED_REQUESTS_BATCH_SIZE = 100;
    private const QUEUED_REQUESTS_MAX_BATCHES = 50;
    /**
     * Purge batches per table per run. Capped so a large backlog cannot keep the worker busy deleting.
     */
    private const PURGE_MAX_BATCHES = 20;

    /**
     * @var JobResult
     */
    private JobResult $jobResult;

    /**
     * @var EntityRepositoryInterface
     */
    private EntityRepositoryInterface $eventRepository;

    /**
     * @var QueuedEventRequestClaimer
     */
    private QueuedEventRequestClaimer $queuedEventRequestClaimer;

    /**
     * @var ScheduleBackgroundJob
     */
    private ScheduleBackgroundJob $scheduleBackgroundJob;

    /**
     * @var GetValidChannels
     */
    private GetValidChannels $getValidChannels;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param EntityRepositoryInterface $eventRepository
     * @param QueuedEventRequestClaimer $queuedEventRequestClaimer
     * @param ScheduleBackgroundJob $scheduleBackgroundJob
     * @param GetValidChannels $getValidChannels
     * @param LoggerInterface $logger
     */
    public function __construct(
        EntityRepositoryInterface $eventRepository,
        QueuedEventRequestClaimer $queuedEventRequestClaimer,
        ScheduleBackgroundJob $scheduleBackgroundJob,
        GetValidChannels $getValidChannels,
        LoggerInterface $logger
    ) {
        $this->eventRepository = $eventRepository;
        $this->queuedEventRequestClaimer = $queuedEventRequestClaimer;
        $this->scheduleBackgroundJob = $scheduleBackgroundJob;
        $this->getValidChannels = $getValidChannels;
        $this->logger = $logger;
    }

    /**
     * @param EventsProcessingMessage $message
     *
     * @return JobResult
     * @throws \Exception
     */
    public function execute(object $message): JobResult
    {
        $this->jobResult = new JobResult();
        $context = $message->getContext();
        $channelIds = $this->getValidChannels
            ->execute($context)
            ->map(
                fn(SalesChannelEntity $channel) => $channel->getId()
            );
        $channelIds = \array_values($channelIds);

        // Before the channel check: queued requests must not outlive the retention limit when no channel is valid.
        $this->purgeQueuedRequests(CartRequestDefinition::ENTITY_NAME, 'cart');
        $this->purgeQueuedRequests(StartedCheckoutRequestDefinition::ENTITY_NAME, 'started checkout');

        if (empty($channelIds)) {
            $this->jobResult->addMessage(
                new Message\WarningMessage('There are no configured channels - skipping.')
            );

            return $this->jobResult;
        }

        $this->processOrderEvents($context, $message->getJobId(), $channelIds);
        $this->processCustomerProfileEvents($context, $message->getJobId(), $channelIds);
        $this->processSubscriberEvents($context, $message->getJobId(), $channelIds);

        $jobId = $message->getJobId();
        $this->processQueuedRequests(
            CartRequestDefinition::ENTITY_NAME,
            'cart',
            $channelIds,
            fn (array $ids) => $this->scheduleBackgroundJob->scheduleCartEventsSyncJob($ids, $jobId, $context)
        );
        $this->processQueuedRequests(
            StartedCheckoutRequestDefinition::ENTITY_NAME,
            'started checkout',
            $channelIds,
            fn (array $ids) => $this->scheduleBackgroundJob->scheduleStartedCheckoutEventsSyncJob($ids, $jobId, $context)
        );

        return $this->jobResult;
    }

    /**
     * @param Context $context
     * @param string $parentJobId
     * @param array $channelIds
     *
     * @return void
     */
    private function processCustomerProfileEvents(Context $context, string $parentJobId, array $channelIds): void
    {
        $total = 0;
        $iterator = $this->getEventRepoIterator(
            $context,
            [EventsTrackerInterface::CUSTOMER_WRITTEN_EVENT],
            $channelIds
        );

        while (($events = $iterator->fetch()) !== null) {
            $customerIds = $events->map(fn (EventEntity $event) => $event->getEntityId());
            $customerIds = array_values(array_unique($customerIds));
            $total += \count($customerIds);
            $this->scheduleBackgroundJob->scheduleCustomerProfilesSyncJob($customerIds, $parentJobId, $context);
            $this->deleteProcessedEvents($context, $events->getEntities());
        }

        if ($total > 0) {
            $this->jobResult->addMessage(
                new Message\InfoMessage(\sprintf('Total %s customer events was scheduled.', $total))
            );
        }
    }

    /**
     * Guarded so a missing table or column right after a plugin update cannot block the other event types.
     */
    private function purgeQueuedRequests(string $table, string $label): void
    {
        try {
            $dropped = 0;

            for ($batch = 0; $batch < self::PURGE_MAX_BATCHES; ++$batch) {
                $batchDropped = $this->queuedEventRequestClaimer->purge($table);
                $dropped += $batchDropped;

                if ($batchDropped === 0) {
                    break;
                }
            }

            if ($dropped > 0) {
                $droppedMessage = \sprintf(
                    'Dropped %s %s events that could not be sent within %s attempts or %s hours.',
                    $dropped,
                    $label,
                    QueuedEventRequestClaimer::MAX_ATTEMPTS,
                    QueuedEventRequestClaimer::MAX_AGE_HOURS
                );
                // An error, not a warning: the scheduler deletes a job without child jobs unless it has errors.
                $this->logger->error($droppedMessage);
                $this->jobResult->addMessage(new Message\ErrorMessage($droppedMessage));
            }
        } catch (\Throwable $e) {
            $this->addQueueFailure($label, $e);
        }
    }

    /**
     * Guarded so a missing table or column right after a plugin update cannot block the other event types.
     *
     * @param callable(string[]): void $scheduleJob
     */
    private function processQueuedRequests(string $table, string $label, array $channelIds, callable $scheduleJob): void
    {
        try {
            $total = 0;

            for ($batch = 0; $batch < self::QUEUED_REQUESTS_MAX_BATCHES; ++$batch) {
                $ids = $this->queuedEventRequestClaimer->claim($table, $channelIds, self::QUEUED_REQUESTS_BATCH_SIZE);

                if (empty($ids)) {
                    break;
                }

                $total += \count($ids);
                $scheduleJob($ids);
            }

            if ($total > 0) {
                $this->jobResult->addMessage(
                    new Message\InfoMessage(\sprintf('Total %s %s events was scheduled.', $total, $label))
                );
            }
        } catch (\Throwable $e) {
            $this->addQueueFailure($label, $e);
        }
    }

    private function addQueueFailure(string $label, \Throwable $e): void
    {
        $this->logger->error(
            \sprintf('Could not process %s events, reason: %s', $label, $e->getMessage()),
            ['exception' => $e]
        );
        // An error, not a warning: the scheduler deletes a job without child jobs unless it has errors.
        $this->jobResult->addMessage(
            new Message\ErrorMessage(
                \sprintf('%s events could not be processed. See the logs for detailed information', \ucfirst($label))
            )
        );
    }

    /**
     * @param Context $context
     * @param string $parentJobId
     * @param array $channelIds
     *
     * @return void
     */
    private function processOrderEvents(Context $context, string $parentJobId, array $channelIds): void
    {
        $total = 0;
        $iterator = $this->getEventRepoIterator(
            $context,
            \array_keys(EventsTrackerInterface::ORDER_EVENTS),
            $channelIds
        );

        while (($eventIds = $iterator->fetchIds()) !== null) {
            $total += \count($eventIds);
            $this->scheduleBackgroundJob->scheduleOrderEventsSyncJob($eventIds, $parentJobId, $context);
        }

        if ($total > 0) {
            $this->jobResult->addMessage(
                new Message\InfoMessage(\sprintf('Total %s order events was scheduled.', $total))
            );
        }
    }

    /**
     * @param Context $context
     * @param string $parentJobId
     * @param array $channelIds
     * @param array $excludedEmailsMap
     *
     * @return void
     */
    private function processSubscriberEvents(
        Context $context,
        string $parentJobId,
        array $channelIds
    ): void
    {
        $total = 0;

        $iterator = $this->getEventRepoIterator($context, EventsTrackerInterface::SUBSCRIBER_EVENTS, $channelIds);

        while (($events = $iterator->fetch()) !== null) {
            $subscriberIds = $events->map(fn(EventEntity $event) => $event->getEntityId());
            $total += \count($subscriberIds);

            $this->scheduleBackgroundJob->scheduleSubscriberSyncJob(
                $subscriberIds,
                $parentJobId,
                $context,
                self::REALTIME_SUBSCRIBERS_OPERATION_LABEL
            );

            $this->deleteProcessedEvents($context, $events->getEntities());
        }

        if ($total > 0) {
            $this->jobResult->addMessage(
                new Message\InfoMessage(\sprintf('Total %s subscriber events was scheduled.', $total))
            );
        }
    }

    /**
     * @param Context $context
     * @param EntityCollection $events
     *
     * @return void
     */
    private function deleteProcessedEvents(Context $context, EntityCollection $events): void
    {
        $deleteDataSet = array_map(function ($id) {
            return ['id' => $id];
        }, array_values($events->getIds()));
        $this->eventRepository->delete($deleteDataSet, $context);
    }

    /**
     * @param Context $context
     * @param array $eventTypes
     * @param array $channelIds
     *
     * @return RepositoryIterator
     */
    private function getEventRepoIterator(Context $context, array $eventTypes, array $channelIds): RepositoryIterator
    {
        $criteria = new Criteria();
        $criteria->addFilter(
            new EqualsAnyFilter('type', $eventTypes),
            new EqualsAnyFilter('salesChannelId', $channelIds)
        );
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));
        $criteria->setLimit(100);

        return new RepositoryIterator($this->eventRepository, $context, $criteria);
    }
}
