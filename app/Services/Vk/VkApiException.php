<?php
namespace App\Services\Vk;

final class VkApiException extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $apiCode = null)
    {
        parent::__construct($reason); // Never include VK error text or credentials.
    }
}
