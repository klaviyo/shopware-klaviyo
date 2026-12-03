<?php

declare(strict_types=1);

namespace Klaviyo\Integration\Klaviyo\Client\Serializer\Normalizer;

use Klaviyo\Integration\Klaviyo\Client\ApiTransfer\Message\Profiles\Update\UpdateProfileRequest;

class UpdateProfileRequestNormalizer extends AbstractNormalizer
{
    public function normalize(mixed $object, string $format = null, array $context = []): array
    {
        $customerProperties = $object->getCustomerProperties();

        $properties = array_merge(
            [
                'birthday' => $customerProperties->getBirthday(),
                'salesChannelId' => $customerProperties->getSalesChannelId(),
                'salesChannelName' => $customerProperties->getSalesChannelName(),
                'boundedSalesChannelId' => $customerProperties->getBoundedSalesChannelId(),
                'boundedSalesChannelName' => $customerProperties->getBoundedSalesChannelName(),
                'language' => $customerProperties->getLocaleCode(),
            ],
            $customerProperties->getCustomFields()
        );

        $data = ['data' => ['type' => 'profile', 'id' => $object->getProfileId(), 'attributes' => [
            'email' => $customerProperties->getEmail(),
            'phone_number' => $customerProperties->getPhoneNumber(),
            'first_name' => $customerProperties->getFirstName(),
            'last_name' => $customerProperties->getLastName(),
            'location' => [
                'address1' => $customerProperties->getAddress(),
                'city' => $customerProperties->getCity(),
                'country' => $customerProperties->getCountry(),
                'region' => $customerProperties->getRegion(),
                'zip' => $customerProperties->getZip(),
            ],
            'properties' => $properties,
        ]]];

        if (!empty($customerProperties->getLocaleCode())) {
            $data['data']['attributes']['locale'] = $customerProperties->getLocaleCode();
        }

        return $data;
    }

    public function supportsNormalization(mixed $data, string $format = null, array $context = []): bool
    {
        return $data instanceof UpdateProfileRequest;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            UpdateProfileRequest::class => true,
        ];
    }
}
