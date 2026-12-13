<?php
namespace App\Services\Vk;

final class VkApiException extends \RuntimeException
{
    public function phoneStatus(): ?string
    {
        // VK API 5.199: 146 = mobile number unknown, 3301 = phone validation needed.
        // 17 (generic validation), captcha and permission errors are NOT proof.
        return match ($this->apiCode) {
            146 => 'phone_missing',
            3301 => 'phone_validation_required',
            default => null,
        };
    }

    public function __construct(public readonly string $reason, public readonly ?int $apiCode = null)
    {
        parent::__construct($reason); // Never include VK error text or credentials.
    }
}
