<?php

namespace App\Services\Sms;

class SmsResult
{
    /**
     * @param  array<string, mixed>  $requestPayload
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $providerMessageId = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $responseBody = null,
        public readonly ?string $error = null,
        public readonly array $requestPayload = [],
    ) {}

    public static function pendingConfiguration(string $message): self
    {
        return new self('pending_configuration', error: $message);
    }

    public static function accepted(?string $messageId, ?int $httpStatus = null, ?string $response = null): self
    {
        return new self('accepted', $messageId, $httpStatus, $response);
    }

    /**
     * A local sandbox acknowledgement. It never represents a real gateway submission.
     */
    public static function sandboxAccepted(?string $messageId, ?int $httpStatus = null, ?string $response = null): self
    {
        return new self('sandbox_accepted', $messageId, $httpStatus, $response);
    }

    public static function failed(string $error, ?int $httpStatus = null, ?string $response = null): self
    {
        return new self('failed', null, $httpStatus, $response, $error);
    }
}
