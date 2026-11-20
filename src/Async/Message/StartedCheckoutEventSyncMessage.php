<?php declare(strict_types=1);

namespace Klaviyo\Integration\Async\Message;

use Klaviyo\Integration\Model\UseCase\Operation\StartedCheckoutEventSyncOperation;
use Klaviyo\Integration\Od\Scheduler\Async\ParentAwareMessageInterface;
use Shopware\Core\Framework\Context;

class StartedCheckoutEventSyncMessage extends AbstractBasicMessage implements ParentAwareMessageInterface
{
    private array $eventRequestIds;
    private string $parentJobId;
    protected static string $defaultName = 'Started Checkout Events Sync Operation';

    public function __construct(
        string $jobId,
        string $parentJobId,
        array $eventRequestIds,
        ?string $name = null,
        ?Context $context = null
    ) {
        parent::__construct($jobId, $name, $context);
        $this->eventRequestIds = $eventRequestIds;
        $this->parentJobId = $parentJobId;
    }

    public function getEventRequestIds(): array
    {
        return $this->eventRequestIds;
    }

    public function getHandlerCode(): string
    {
        return StartedCheckoutEventSyncOperation::OPERATION_HANDLER_CODE;
    }

    public function getParentJobId(): string
    {
        return $this->parentJobId;
    }
}
