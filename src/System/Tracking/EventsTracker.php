<?php

declare(strict_types=1);

namespace Klaviyo\Integration\System\Tracking;

use Klaviyo\Integration\Configuration\ConfigurationRegistry;
use Klaviyo\Integration\Exception\JobRuntimeWarningException;
use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\EventTracking\Common\EventTrackingResponse;
use Klaviyo\Integration\Klaviyo\Client\ClientResult;
use Klaviyo\Integration\Klaviyo\FrontendApi\DTO\StartedCheckoutEventTrackingRequest;
use Klaviyo\Integration\Klaviyo\Gateway\KlaviyoGateway;
use Klaviyo\Integration\Klaviyo\Gateway\Result\EventTrackingResult;
use Klaviyo\Integration\Klaviyo\Gateway\Result\OrderTrackingResult;
use Klaviyo\Integration\System\Tracking\Event\Cart\CartEventRequestBag;
use Klaviyo\Integration\System\Tracking\Event\Customer\ProfileEventsBag;
use Klaviyo\Integration\System\Tracking\Event\Order\OrderTrackingEventsBag;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Customer\CustomerCollection;
use Shopware\Core\Framework\Context;

class EventsTracker implements EventsTrackerInterface
{
    private KlaviyoGateway $gateway;
    private ConfigurationRegistry $configurationRegistry;
    private LoggerInterface $logger;

    public function __construct(
        KlaviyoGateway $gateway,
        ConfigurationRegistry $configurationRegistry,
        LoggerInterface $logger
    ) {
        $this->gateway = $gateway;
        $this->configurationRegistry = $configurationRegistry;
        $this->logger = $logger;
    }

    public function trackPlacedOrders(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if ($configuration->isTrackPlacedOrder()) {
                $placedOrderTrackingResult = $this->gateway->trackPlacedOrders($context, $channelId, $events);
                $trackingResult->mergeWith($placedOrderTrackingResult);
            }
        }

        return $trackingResult;
    }

    public function trackOrderedProducts(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if ($configuration->isTrackOrderedProduct()) {
                $orderedProductTrackingResult = $this->gateway->trackOrderedProducts($context, $channelId, $events);
                $trackingResult->mergeWith($orderedProductTrackingResult);
            }
        }

        return $trackingResult;
    }

    public function trackFulfilledOrders(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if (!$configuration->isTrackFulfilledOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackFulfilledOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackCanceledOrders(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if (!$configuration->isTrackCanceledOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackCancelledOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackRefundOrders(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if (!$configuration->isTrackRefundedOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackRefundedOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackAddedToCart(Context $context, CartEventRequestBag $requestBag): EventTrackingResult
    {
        $trackingResult = new EventTrackingResult();

        foreach ($requestBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);

            if (!$configuration->isTrackAddedToCart()) {
                continue;
            }

            $clientResult = $this->gateway->trackAddedToCartRequests($channelId, $events);

            foreach ($events as $event) {
                $this->collectRequestErrors($clientResult, $event, $trackingResult);
            }
        }

        return $trackingResult;
    }

    public function trackCustomerWritten(Context $context, ProfileEventsBag $trackingBag): array
    {
        $warningMessages = [];

        foreach ($trackingBag->all() as $channelId => $customerEntities) {
            // TODO: maybe add enable/disable setting in future?
            $customerCollection = new CustomerCollection();

            foreach ($customerEntities as $customer) {
                $customerEmail = $customer->getEmail();

                if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
                    $warningMessages[] = \sprintf('Unable to track customer with invalid email: %s', $customerEmail);
                    continue;
                }

                $customerCollection->add($customer);
            }

            $this->gateway->upsertCustomerProfiles($context, $channelId, $customerCollection);
        }

        return $warningMessages;
    }

    public function trackShippedOrder(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if (!$configuration->isTrackShippedOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackShippedOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackPaiedOrders(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            // Added paid config or not
            if (!$configuration->isTrackPaidOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackPaiedOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackPartiallyPaidOrders(Context $context, OrderTrackingEventsBag $trackingBag): OrderTrackingResult
    {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            // Added paid config or not
            if (!$configuration->isTrackPaidOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackPartiallyPaidOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackPartiallyShippedOrder(
        Context $context,
        OrderTrackingEventsBag $trackingBag
    ): OrderTrackingResult {
        $trackingResult = new OrderTrackingResult();

        foreach ($trackingBag->all() as $channelId => $events) {
            $configuration = $this->configurationRegistry->getConfiguration($channelId);
            $context->orderIdentificationFlag = $configuration->getOrderIdentification();
            $context->productIdentificationType = $configuration->getBisVariantField();

            if (!$configuration->isTrackShippedOrder()) {
                continue;
            }

            $channelTrackingResult = $this->gateway->trackPartiallyShippedOrders($context, $channelId, $events);
            $trackingResult->mergeWith($channelTrackingResult);
        }

        return $trackingResult;
    }

    public function trackStartedCheckout(
        Context $context,
        StartedCheckoutEventTrackingRequest $request,
        string $salesChannelId
    ): EventTrackingResult {
        $trackingResult = new EventTrackingResult();
        $configuration = $this->configurationRegistry->getConfiguration($salesChannelId);

        if (!$configuration->isTrackStartedCheckout()) {
            return $trackingResult;
        }

        $clientResult = $this->gateway->trackStartedCheckoutRequests($salesChannelId, [$request]);

        $this->collectRequestErrors($clientResult, $request, $trackingResult);

        return $trackingResult;
    }

    private function collectRequestErrors(
        ClientResult $clientResult,
        object $request,
        EventTrackingResult $trackingResult
    ): void {
        $errors = $clientResult->getErrorsForRequest($request);

        foreach ($errors as $error) {
            $trackingResult->addFailedRequest($request, $error);
        }

        $response = $clientResult->findRequestResponse($request);

        if ($response === null) {
            if (empty($errors)) {
                // Delivery is unknown, so keep the event for a retry.
                $trackingResult->addFailedRequest(
                    $request,
                    new \RuntimeException('No response was received for the Klaviyo event.')
                );
            }

            return;
        }

        if ($response instanceof EventTrackingResponse && !$response->isSuccess()) {
            $trackingResult->addFailedRequest($request, new \RuntimeException(\sprintf(
                'Klaviyo rejected the event, reason: %s',
                $response->getErrorDetails() ?? 'unknown'
            )));
        }
    }
}
