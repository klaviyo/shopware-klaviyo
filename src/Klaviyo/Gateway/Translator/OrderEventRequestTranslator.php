<?php

namespace Klaviyo\Integration\Klaviyo\Gateway\Translator;

use Klaviyo\Integration\Configuration\ConfigurationRegistry;
use Klaviyo\Integration\Entity\Helper\AddressDataHelper;
use Klaviyo\Integration\Entity\Helper\ProductDataHelper;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\Common\Address;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\AbstractOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\CanceledOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\DTO\DiscountInfo;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\DTO\DiscountInfoCollection;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\DTO\OrderProductItemInfo;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\DTO\OrderProductItemInfoCollection;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\FulfilledOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\PaidOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\ShippedOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\PlacedOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\OrderEvent\RefundedOrderEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Client\Exception\OrderItemProductNotFound;
use Klaviyo\Integration\Klaviyo\Gateway\Exception\TranslationException;
use Klaviyo\Integration\Utils\Reflection\ReflectionHelper;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;

class OrderEventRequestTranslator
{
    private const ORDER_CANCELLED_REASON = 'Cancelled by shopware 6';
    private const ORDER_REFUND_REASON = 'Refund by shopware 6';
    private const ORDER_PAID_REASON = 'Paid by shopware 6';

    private EntityRepository $productRepository;
    private EntityRepository $orderAddressRepository;
    private EntityRepository $orderDeliveryRepository;
    private EntityRepository $orderLineItemRepository;
    private AddressDataHelper $addressDataHelper;
    private CustomerPropertiesTranslator $orderCustomerPropertiesTranslator;
    private ProductDataHelper $productDataHelper;
    private ConfigurationRegistry $configurationRegistry;

    public function __construct(
        EntityRepository $productRepository,
        EntityRepository $orderAddressRepository,
        EntityRepository $orderDeliveryRepository,
        EntityRepository $orderLineItemRepository,
        AddressDataHelper $addressDataHelper,
        ProductDataHelper $productDataHelper,
        CustomerPropertiesTranslator $orderCustomerPropertiesTranslator,
        ConfigurationRegistry $configurationRegistry
    ) {
        $this->productRepository = $productRepository;
        $this->orderAddressRepository = $orderAddressRepository;
        $this->orderDeliveryRepository = $orderDeliveryRepository;
        $this->orderLineItemRepository = $orderLineItemRepository;
        $this->addressDataHelper = $addressDataHelper;
        $this->productDataHelper = $productDataHelper;
        $this->orderCustomerPropertiesTranslator = $orderCustomerPropertiesTranslator;
        $this->configurationRegistry = $configurationRegistry;
    }

    public function translateToPlacedOrderEventRequest(
        Context $context,
        OrderEntity $orderEntity
    ): PlacedOrderEventTrackingRequest {
        /** @var PlacedOrderEventTrackingRequest $result */
        $result = $this->translateToOrderEventTrackingRequest(
            $context,
            PlacedOrderEventTrackingRequest::class,
            $orderEntity,
            $orderEntity->getOrderDateTime()
        );

        return $result;
    }

    private function translateToDiscountInfoCollection(
        Context $context,
        OrderEntity $orderEntity
    ): DiscountInfoCollection {
        $discounts = new DiscountInfoCollection();
        $this->ensureOrderLineItemsLoaded($context, $orderEntity);
        /** @var OrderLineItemEntity $lineItem */
        foreach ($orderEntity->getLineItems() ?? [] as $lineItem) {
            if (LineItem::PROMOTION_LINE_ITEM_TYPE === $lineItem->getType()) {
                $discounts->add(new DiscountInfo($lineItem->getLabel(), $lineItem->getTotalPrice()));
            }
        }

        return $discounts;
    }

    private function translateOrderAddress(Context $context, ?OrderAddressEntity $orderAddressEntity): ?Address
    {
        if (!$orderAddressEntity) {
            return null;
        }

        $state = $this->addressDataHelper->getAddressRegion($context, $orderAddressEntity);
        $country = $this->addressDataHelper->getAddressCountry($context, $orderAddressEntity);

        return new Address(
            $orderAddressEntity->getFirstName(),
            $orderAddressEntity->getLastName(),
            $orderAddressEntity->getCompany(),
            $orderAddressEntity->getStreet(),
            $orderAddressEntity->getAdditionalAddressLine1(),
            $orderAddressEntity->getCity(),
            $state ? $state->getName() : null,
            $state ? $state->getShortCode() : null,
            $country ? $country->getName() : null,
            $country ? $country->getIso() : null,
            $orderAddressEntity->getZipcode(),
            $orderAddressEntity->getPhoneNumber()
        );
    }

    private function getOrderBillingAddress(Context $context, OrderEntity $orderEntity): OrderAddressEntity
    {
        if ($orderEntity->getBillingAddress()) {
            return $orderEntity->getBillingAddress();
        }

        return $this->getOrderAddressById($context, $orderEntity->getBillingAddressId());
    }

    private function getOrderShippingAddress(Context $context, OrderEntity $orderEntity): ?OrderAddressEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('orderId', $orderEntity->getId()));
        $criteria->addSorting(new FieldSorting('createdAt', 'DESC'));
        $criteria->setLimit(1);

        /** @var OrderDeliveryEntity|null $delivery */
        $delivery = $this->orderDeliveryRepository
            ->search($criteria, $context)
            ->first();

        $shippingOrderAddressId = $delivery?->getShippingOrderAddressId();

        if (!$shippingOrderAddressId) {
            return null;
        }

        return $this->getOrderAddressById($context, $shippingOrderAddressId);
    }

    private function getOrderAddressById(Context $context, string $id): OrderAddressEntity
    {
        $address = $this->orderAddressRepository->search(new Criteria([$id]), $context)->first();
        if (!$address) {
            throw new TranslationException(
                \sprintf('Address[id: %s] was not found', $id)
            );
        }

        return $address;
    }

    public function translateToCanceledOrderEventRequest(
        Context $context,
        OrderEntity $orderEntity,
        \DateTimeInterface $eventHappenedDateTime
    ): CanceledOrderEventTrackingRequest {
        $customerProperties = $this->orderCustomerPropertiesTranslator
            ->translateOrder($context, $orderEntity);

        $discounts = $this->translateToDiscountInfoCollection($context, $orderEntity);
        $products = $this->translateToOrderInfoCollection($context, $orderEntity);

        $billingAddressEntity = $this->getOrderBillingAddress($context, $orderEntity);
        $billingAddress = $this->translateOrderAddress($context, $billingAddressEntity);

        $shippingAddressEntity = $this->getOrderShippingAddress($context, $orderEntity);
        if ($shippingAddressEntity) {
            $shippingAddress = $this->translateOrderAddress($context, $shippingAddressEntity);
        } else {
            $shippingAddress = $billingAddress;
        }

        return new CanceledOrderEventTrackingRequest(
            $orderEntity->getId(),
            $eventHappenedDateTime,
            $customerProperties,
            $orderEntity->getAmountTotal(),
            $orderEntity->getShippingCosts()->getTotalPrice(),
            $context->orderIdentificationFlag == 'order-id' ? $orderEntity->getId() : $orderEntity->getOrderNumber(),
            $discounts,
            $products,
            $billingAddress,
            $shippingAddress,
            self::ORDER_CANCELLED_REASON,
            $this->prepareOrderCustomFields($orderEntity)
        );
    }

    public function translateToPaidOrderEventRequest(
        Context $context,
        OrderEntity $orderEntity,
        \DateTimeInterface $eventHappenedDateTime
    ): PaidOrderEventTrackingRequest {
        $customerProperties = $this->orderCustomerPropertiesTranslator
            ->translateOrder($context, $orderEntity);

        $discounts = $this->translateToDiscountInfoCollection($context, $orderEntity);
        $products = $this->translateToOrderInfoCollection($context, $orderEntity);

        $billingAddressEntity = $this->getOrderBillingAddress($context, $orderEntity);
        $billingAddress = $this->translateOrderAddress($context, $billingAddressEntity);

        $shippingAddressEntity = $this->getOrderShippingAddress($context, $orderEntity);
        if ($shippingAddressEntity) {
            $shippingAddress = $this->translateOrderAddress($context, $shippingAddressEntity);
        } else {
            $shippingAddress = $billingAddress;
        }

        return new PaidOrderEventTrackingRequest(
            $orderEntity->getId(),
            $eventHappenedDateTime,
            $customerProperties,
            $orderEntity->getAmountTotal(),
            $orderEntity->getShippingCosts()->getTotalPrice(),
            $context->orderIdentificationFlag == 'order-id' ? $orderEntity->getId() : $orderEntity->getOrderNumber(),
            $discounts,
            $products,
            $billingAddress,
            $shippingAddress,
            self::ORDER_PAID_REASON,
            $this->prepareOrderCustomFields($orderEntity)
        );
    }

    public function translateToRefundedOrderEventRequest(
        Context $context,
        OrderEntity $orderEntity,
        \DateTimeInterface $eventHappenedDateTime
    ): RefundedOrderEventTrackingRequest {
        $customerProperties = $this->orderCustomerPropertiesTranslator->translateOrder($context, $orderEntity);

        $discounts = $this->translateToDiscountInfoCollection($context, $orderEntity);
        $products = $this->translateToOrderInfoCollection($context, $orderEntity);

        $billingAddressEntity = $this->getOrderBillingAddress($context, $orderEntity);
        $billingAddress = $this->translateOrderAddress($context, $billingAddressEntity);

        $shippingAddressEntity = $this->getOrderShippingAddress($context, $orderEntity);
        if ($shippingAddressEntity) {
            $shippingAddress = $this->translateOrderAddress($context, $shippingAddressEntity);
        } else {
            $shippingAddress = $billingAddress;
        }

        return new RefundedOrderEventTrackingRequest(
            $orderEntity->getId(),
            $eventHappenedDateTime,
            $customerProperties,
            $orderEntity->getAmountTotal(),
            $orderEntity->getShippingCosts()->getTotalPrice(),
            $context->orderIdentificationFlag == 'order-id' ? $orderEntity->getId() : $orderEntity->getOrderNumber(),
            $discounts,
            $products,
            $billingAddress,
            $shippingAddress,
            self::ORDER_REFUND_REASON,
            $this->prepareOrderCustomFields($orderEntity)
        );
    }

    public function translateToFulfilledOrderEventRequest(
        Context $context,
        OrderEntity $orderEntity,
        \DateTimeInterface $eventHappenedDateTime
    ): FulfilledOrderEventTrackingRequest {
        /** @var FulfilledOrderEventTrackingRequest $result */
        $result = $this->translateToOrderEventTrackingRequest(
            $context,
            FulfilledOrderEventTrackingRequest::class,
            $orderEntity,
            $eventHappenedDateTime
        );

        return $result;
    }

    public function translateToShippedOrderEventRequest(
        Context $context,
        OrderEntity $orderEntity,
        \DateTimeInterface $eventHappenedDateTime
    ): ShippedOrderEventTrackingRequest {
        /** @var ShippedOrderEventTrackingRequest $result */
        $result = $this->translateToOrderEventTrackingRequest(
            $context,
            ShippedOrderEventTrackingRequest::class,
            $orderEntity,
            $eventHappenedDateTime
        );

        return $result;
    }

    private function translateToOrderEventTrackingRequest(
        Context $context,
        string $className,
        OrderEntity $orderEntity,
        \DateTimeInterface $eventHappenedDateTime
    ): AbstractOrderEventTrackingRequest {
        if (!ReflectionHelper::isClassInstanceOf($className, AbstractOrderEventTrackingRequest::class)) {
            throw new TranslationException(
                \sprintf(
                    'Unexpected Event tracking request class "%s", descendants of %s expected',
                    $className,
                    AbstractOrderEventTrackingRequest::class
                )
            );
        }

        $customerProperties = $this->orderCustomerPropertiesTranslator
            ->translateOrder($context, $orderEntity);

        $discounts = $this->translateToDiscountInfoCollection($context, $orderEntity);
        $products = $this->translateToOrderInfoCollection($context, $orderEntity);

        $billingAddressEntity = $this->getOrderBillingAddress($context, $orderEntity);
        $billingAddress = $this->translateOrderAddress($context, $billingAddressEntity);

        $shippingAddressEntity = $this->getOrderShippingAddress($context, $orderEntity);
        if ($shippingAddressEntity) {
            $shippingAddress = $this->translateOrderAddress($context, $shippingAddressEntity);
        } else {
            $shippingAddress = $billingAddress;
        }

        /** @var AbstractOrderEventTrackingRequest $request */
        $request = new $className(
            $orderEntity->getId(),
            $eventHappenedDateTime,
            $customerProperties,
            $orderEntity->getAmountTotal(),
            $orderEntity->getShippingCosts()->getTotalPrice(),
            $context->orderIdentificationFlag == 'order-id' ? $orderEntity->getId() : $orderEntity->getOrderNumber(),
            $discounts,
            $products,
            $billingAddress,
            $shippingAddress,
            $this->prepareOrderCustomFields($orderEntity)
        );

        return $request;
    }

    private function translateToOrderInfoCollection(
        Context $context,
        OrderEntity $orderEntity
    ): OrderProductItemInfoCollection {
        $products = new OrderProductItemInfoCollection();

        $this->ensureOrderLineItemsLoaded($context, $orderEntity);
        /** @var OrderLineItemEntity $lineItem */
        foreach ($orderEntity->getLineItems() ?? [] as $lineItem) {
            if ($lineItem->getType() === 'product') {
                try {
                    $product = $this->productDataHelper->getLineItemProduct($context, $lineItem);
                    $productUrl = $this->productDataHelper->getProductViewPageUrlByChannelId(
                        $product,
                        $orderEntity->getSalesChannelId(),
                        $context,
                        $orderEntity->getLanguageId()
                    );
                    $productNumber = $product->getProductNumber();
                    $imageUrl = $this->productDataHelper->getCoverImageUrl($context, $product);
                    $categories = $this->productDataHelper->getCategoryNames($context, $product);
                    $manufacturerName = $this->productDataHelper->getManufacturerName($context, $product) ?? '';
                } catch (OrderItemProductNotFound $e) {
                    // TODO: fix such behavior more elegant in future.
                    $productUrl = $imageUrl = $manufacturerName = '';
                    $productNumber = 'deleted';
                    $categories = [];
                }

                $products->add(
                    new OrderProductItemInfo(
                        $context->productIdentificationType == 'product-id' ? ($lineItem->getProductId() ?? $productNumber) : $productNumber,
                        $productNumber,
                        $lineItem->getLabel(),
                        $lineItem->getQuantity(),
                        $lineItem->getUnitPrice(),
                        $lineItem->getTotalPrice(),
                        $productUrl,
                        $imageUrl,
                        $categories,
                        $manufacturerName
                    )
                );
            }
        }

        return $products;
    }

    private function ensureOrderLineItemsLoaded(
        Context $context,
        OrderEntity $orderEntity
    ): void {
        if ($orderEntity->getLineItems() !== null) {
            return;
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('orderId', $orderEntity->getId()));

        $criteria->addAssociation('product');

        /** @var OrderLineItemCollection $collection */
        $collection = $this->orderLineItemRepository->search($criteria, $context)->getEntities();
        $orderEntity->setLineItems($collection);
    }

    private function prepareOrderCustomFields(OrderEntity $order): array
    {
        if (null === $order) {
            return [];
        }

        $channelId = $order->getSalesChannelId();

        $configuration = $this->configurationRegistry->getConfiguration($channelId);
        $fieldMapping = $configuration->getOrderCustomFieldMapping();
        $customFields = [];

        foreach ($order->getCustomFields() ?? [] as $fieldName => $fieldValue) {
            if (isset($fieldMapping[$fieldName])) {
                $customFields[$fieldMapping[$fieldName]] = $fieldValue;
            }
        }

        return $customFields;
    }
}
