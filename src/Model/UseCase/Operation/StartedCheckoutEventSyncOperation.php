<?php

declare(strict_types=1);

namespace Klaviyo\Integration\Model\UseCase\Operation;

use Klaviyo\Integration\Async\Message\StartedCheckoutEventSyncMessage;
use Klaviyo\Integration\Entity\StartedCheckoutRequest\StartedCheckoutRequestEntity;
use Klaviyo\Integration\System\Tracking\EventsTrackerInterface;
use Klaviyo\Integration\Model\CartRequestSerializer;
use Klaviyo\Integration\Model\QueuedEventRequestClaimer;
use Klaviyo\Integration\Entity\StartedCheckoutRequest\StartedCheckoutRequestDefinition;
use Klaviyo\Integration\Od\Scheduler\Model\Job\{JobHandlerInterface, JobResult, Message};
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepositoryInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Klaviyo\Integration\Klaviyo\FrontendApi\DTO\StartedCheckoutEventTrackingRequest;

class StartedCheckoutEventSyncOperation implements JobHandlerInterface
{
    public const OPERATION_HANDLER_CODE = 'od-klaviyo-started-checkout-event-sync-handler';

    private EventsTrackerInterface $eventsTracker;
    private EntityRepositoryInterface $startedCheckoutRequestRepository;
    private CartRequestSerializer $cartRequestSerializer;
    private LoggerInterface $logger;
    private QueuedEventRequestClaimer $queuedEventRequestClaimer;

    public function __construct(
        EventsTrackerInterface $eventsTracker,
        EntityRepositoryInterface $startedCheckoutRequestRepository,
        CartRequestSerializer $cartRequestSerializer,
        LoggerInterface $logger,
        QueuedEventRequestClaimer $queuedEventRequestClaimer
    ) {
        $this->eventsTracker = $eventsTracker;
        $this->startedCheckoutRequestRepository = $startedCheckoutRequestRepository;
        $this->cartRequestSerializer = $cartRequestSerializer;
        $this->logger = $logger;
        $this->queuedEventRequestClaimer = $queuedEventRequestClaimer;
    }

    /**
     * @param StartedCheckoutEventSyncMessage $message
     */
    public function execute(object $message): JobResult
    {
        $messages = [
            new Message\InfoMessage('Starting Started Checkout Events Sync Operation...')
        ];
        $result = new JobResult();
        $context = $message->getContext();
        $eventRequestIds = $this->queuedEventRequestClaimer->startAttempt(
            StartedCheckoutRequestDefinition::ENTITY_NAME,
            $message->getEventRequestIds()
        );

        if (empty($eventRequestIds)) {
            $result->addMessage(new Message\InfoMessage('No "Started Checkout" events left to process.'));

            return $result;
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsAnyFilter('id', $eventRequestIds));
        $events = $this->startedCheckoutRequestRepository->search($criteria, $context);

        if ($events->count() > 0) {
            $messages[] = new Message\InfoMessage(
                \sprintf('Total %s "Started Checkout" events to process.', $events->count())
            );
        }

        $requestsByChannel = [];
        $eventRequestIdByObjectId = [];
        $failedEventRequestIds = [];

        /** @var StartedCheckoutRequestEntity $event */
        foreach ($events as $event) {
            try {
                $request = $this->cartRequestSerializer->decode($event->getSerializedRequest());

                if (!$request instanceof StartedCheckoutEventTrackingRequest) {
                    throw new \RuntimeException(\sprintf('Decoded request is not an instance of StartedCheckoutEventTrackingRequest, %s given', \get_class($request)));
                }

                $requestsByChannel[$event->getSalesChannelId()][] = $request;
                $eventRequestIdByObjectId[\spl_object_id($request)] = $event->getId();
            } catch (\Throwable $e) {
                $this->logger->error($e->getMessage());
                $messages[] = new Message\ErrorMessage(
                    'Decoding Started Checkout event sync failed. See the logs for detailed information'
                );
                $failedEventRequestIds[] = $event->getId();
            }
        }

        foreach ($requestsByChannel as $salesChannelId => $requests) {
            foreach ($requests as $request) {
                try {
                    $trackingResult = $this->eventsTracker->trackStartedCheckout($context, $request, $salesChannelId);
                    $failedRequestErrors = $trackingResult->getFailedRequestErrors();

                    if (!empty($failedRequestErrors)) {
                        foreach ($failedRequestErrors as $errors) {
                            foreach ($errors as $error) {
                                $this->logger->error($error->getMessage());
                            }
                        }

                        $messages[] = new Message\ErrorMessage(
                            'Tracking Started Checkout event sync failed. See the logs for detailed information'
                        );
                        $objectId = \spl_object_id($request);
                        if (isset($eventRequestIdByObjectId[$objectId])) {
                            $failedEventRequestIds[] = $eventRequestIdByObjectId[$objectId];
                        }
                    }
                } catch (\Throwable $e) {
                    $this->logger->error($e->getMessage());
                    $messages[] = new Message\ErrorMessage(
                        'Tracking Started Checkout event sync failed. See the logs for detailed information'
                    );
                    $objectId = \spl_object_id($request);
                    if (isset($eventRequestIdByObjectId[$objectId])) {
                        $failedEventRequestIds[] = $eventRequestIdByObjectId[$objectId];
                    }
                }
            }
        }

        // The wait before the next attempt starts now, not when the job started.
        $this->queuedEventRequestClaimer->scheduleRetry(StartedCheckoutRequestDefinition::ENTITY_NAME, $failedEventRequestIds);

        $successEventRequestIds = \array_diff($eventRequestIds, $failedEventRequestIds);

        if (!empty($successEventRequestIds)) {
            $deleteDataSet = array_map(fn($id) => ['id' => $id], $successEventRequestIds);
            $this->startedCheckoutRequestRepository->delete($deleteDataSet, $context);
        }

        if (count($messages)) {
            array_walk($messages, fn($msg) => $result->addMessage($msg));
            $result->addMessage(new Message\InfoMessage('Operation finished.'));
        }

        return $result;
    }
}
