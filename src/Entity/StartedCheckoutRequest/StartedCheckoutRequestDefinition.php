<?php declare(strict_types=1);

namespace Klaviyo\Integration\Entity\StartedCheckoutRequest;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class StartedCheckoutRequestDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'klaviyo_job_started_checkout_request';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return StartedCheckoutRequestEntity::class;
    }

    public function getCollectionClass(): string
    {
        return StartedCheckoutRequestCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        $idField = (new IdField('id', 'id'))->addFlags(new Required(), new PrimaryKey());
        $channelIdField = (new IdField('sales_channel_id', 'salesChannelId'))->addFlags(new Required());
        $requestField = (new LongTextField('serialized_request', 'serializedRequest'))->addFlags(new Required());

        return new FieldCollection([
            $idField,
            $channelIdField,
            $requestField,
            new IntField('attempts', 'attempts'),
            new DateTimeField('next_attempt_at', 'nextAttemptAt'),
        ]);
    }
}
