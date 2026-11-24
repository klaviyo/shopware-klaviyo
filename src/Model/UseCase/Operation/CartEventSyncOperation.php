<?php declare(strict_types=1);

namespace Klaviyo\Integration\Model\UseCase\Operation;

use Klaviyo\Integration\Async\Message\CartEventSyncMessage;
use Klaviyo\Integration\Entity\CartRequest\CartRequestEntity;
use Klaviyo\Integration\Model\CartRequestSerializer;
use Klaviyo\Integration\Model\QueuedEventRequestClaimer;
use Klaviyo\Integration\Entity\CartRequest\CartRequestDefinition;
use Klaviyo\Integration\System\Tracking\Event\Cart\CartEventRequestBag;
use Klaviyo\Integration\System\Tracking\EventsTrackerInterface;
use Klaviyo\Integration\Od\Scheduler\Model\Job\{JobHandlerInterface, JobResult, Message};
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepositoryInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Psr\Log\LoggerInterface;

class CartEventSyncOperation implements JobHandlerInterface
{
    public const OPERATION_HANDLER_CODE = 'od-klaviyo-cart-event-sync-handler';

    private EventsTrackerInterface $eventsTracker;
    private EntityRepositoryInterface $cartEventRequestRepository;
    private CartRequestSerializer $cartRequestSerializer;
    private LoggerInterface $logger;
    private QueuedEventRequestClaimer $queuedEventRequestClaimer;

    public function __construct(
        EventsTrackerInterface $eventsTracker,
        EntityRepositoryInterface $cartEventRequestRepository,
        CartRequestSerializer $cartRequestSerializer,
        LoggerInterface $logger,
        QueuedEventRequestClaimer $queuedEventRequestClaimer
    ) {
        $this->eventsTracker = $eventsTracker;
        $this->cartEventRequestRepository = $cartEventRequestRepository;
        $this->cartRequestSerializer = $cartRequestSerializer;
        $this->logger = $logger;
        $this->queuedEventRequestClaimer = $queuedEventRequestClaimer;
    }

    /**
     * @param CartEventSyncMessage $message
     * @return JobResult
     */
    public function execute(object $message): JobResult
    {
        $messages = [
            new Message\InfoMessage('Starting Added To Cart Events Sync Operation...')
        ];
        $result = new JobResult();
        $context = $message->getContext();
        $eventRequestIds = $this->queuedEventRequestClaimer->startAttempt(
            CartRequestDefinition::ENTITY_NAME,
            $message->getEventRequestIds()
        );

        if (empty($eventRequestIds)) {
            $result->addMessage(new Message\InfoMessage('No "Added To Cart" events left to process.'));

            return $result;
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsAnyFilter('id', $eventRequestIds));
        $cartEvents = $this->cartEventRequestRepository->search($criteria, $context);

        if ($cartEvents->count() > 0) {
            $messages[] = new Message\InfoMessage(
                \sprintf('Total %s "Added To Cart" events to process.', $cartEvents->count())
            );
        }

        $failedEventRequestIds = [];
        $decodedEvents = [];

        /** @var CartRequestEntity $cartEvent */
        foreach ($cartEvents as $cartEvent) {
            try {
                $decodedEvents[] = [
                    'request' => $this->cartRequestSerializer->decode($cartEvent->getSerializedRequest()),
                    'salesChannelId' => $cartEvent->getSalesChannelId(),
                    'id' => $cartEvent->getId(),
                ];
            } catch (\Throwable $e) {
                $this->logger->error($e->getMessage());
                $messages[] = new Message\ErrorMessage(
                    'Cart event sync failed. See the logs for detailed information'
                );
                $failedEventRequestIds[] = $cartEvent->getId();
            }
        }

        foreach ($decodedEvents as $decodedEvent) {
            try {
                $requestBag = new CartEventRequestBag();
                $requestBag->add($decodedEvent['request'], $decodedEvent['salesChannelId']);
                $trackingResult = $this->eventsTracker->trackAddedToCart($context, $requestBag);
                $failedRequestErrors = $trackingResult->getFailedRequestErrors();

                foreach ($failedRequestErrors as $errors) {
                    foreach ($errors as $error) {
                        $this->logger->error($error->getMessage());
                    }
                }

                if (!empty($failedRequestErrors)) {
                    $messages[] = new Message\ErrorMessage(
                        'Cart event sync failed. See the logs for detailed information'
                    );
                    $failedEventRequestIds[] = $decodedEvent['id'];
                }
            } catch (\Throwable $e) {
                $this->logger->error($e->getMessage());
                $messages[] = new Message\ErrorMessage(
                    'Cart event sync failed. See the logs for detailed information'
                );
                $failedEventRequestIds[] = $decodedEvent['id'];
            }
        }

        // The wait before the next attempt starts now, not when the job started.
        $this->queuedEventRequestClaimer->scheduleRetry(CartRequestDefinition::ENTITY_NAME, $failedEventRequestIds);

        $successEventRequestIds = array_diff($eventRequestIds, $failedEventRequestIds);

        if (!empty($successEventRequestIds)) {
            $deleteDataSet = array_map(fn($id) => ['id' => $id], $successEventRequestIds);
            $this->cartEventRequestRepository->delete($deleteDataSet, $context);
        }

        if (count($messages)) {
            array_walk($messages, fn($msg) => $result->addMessage($msg));
            $result->addMessage(new Message\InfoMessage('Operation finished.'));
        }

        return $result;
    }
}
