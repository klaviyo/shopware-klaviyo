<?php declare(strict_types=1);

namespace Klaviyo\Integration\Klaviyo\Gateway\Result;

class EventTrackingResult
{
    private array $errorMap = [];

    public function addFailedRequest(object $request, \Throwable $reason): void
    {
        $this->errorMap[spl_object_id($request)][] = $reason;
    }

    public function getFailedRequestErrors(): array
    {
        return $this->errorMap;
    }

    public function mergeWith(EventTrackingResult $trackingResult): EventTrackingResult
    {
        foreach ($trackingResult->getFailedRequestErrors() as $objectId => $errorArray) {
            foreach ($errorArray as $error) {
                $this->errorMap[$objectId][] = $error;
            }
        }

        return $this;
    }
}
