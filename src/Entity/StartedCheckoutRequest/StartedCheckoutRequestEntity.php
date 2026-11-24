<?php declare(strict_types=1);

namespace Klaviyo\Integration\Entity\StartedCheckoutRequest;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class StartedCheckoutRequestEntity extends Entity
{
    use EntityIdTrait;

    protected string $salesChannelId;
    protected string $serializedRequest;
    protected int $attempts = 0;
    protected ?\DateTimeInterface $nextAttemptAt = null;

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    public function setSalesChannelId(string $salesChannelId): void
    {
        $this->salesChannelId = $salesChannelId;
    }

    public function getSerializedRequest(): string
    {
        return $this->serializedRequest;
    }

    public function setSerializedRequest(string $serializedRequest): void
    {
        $this->serializedRequest = $serializedRequest;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function setAttempts(int $attempts): void
    {
        $this->attempts = $attempts;
    }

    public function getNextAttemptAt(): ?\DateTimeInterface
    {
        return $this->nextAttemptAt;
    }

    public function setNextAttemptAt(?\DateTimeInterface $nextAttemptAt): void
    {
        $this->nextAttemptAt = $nextAttemptAt;
    }
}
