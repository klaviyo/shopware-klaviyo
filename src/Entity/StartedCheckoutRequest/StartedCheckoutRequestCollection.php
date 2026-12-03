<?php declare(strict_types=1);

namespace Klaviyo\Integration\Entity\StartedCheckoutRequest;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @method void                              add(StartedCheckoutRequestEntity $entity)
 * @method void                              set(string $key, StartedCheckoutRequestEntity $entity)
 * @method StartedCheckoutRequestEntity[]    getIterator()
 * @method StartedCheckoutRequestEntity[]    getElements()
 * @method StartedCheckoutRequestEntity|null get(string $key)
 * @method StartedCheckoutRequestEntity|null first()
 * @method StartedCheckoutRequestEntity|null last()
 */
class StartedCheckoutRequestCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return StartedCheckoutRequestEntity::class;
    }
}
