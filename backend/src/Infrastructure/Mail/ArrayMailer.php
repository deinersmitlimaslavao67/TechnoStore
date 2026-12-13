<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/**
 * Implementación en memoria de MailerInterface para pruebas sin SMTP real.
 */
final class ArrayMailer implements MailerInterface
{
    /** @var MailMessage[] */
    private array $sent = [];

    public function __construct(private bool $returnValue = true)
    {
    }

    public function send(MailMessage $message): bool
    {
        $this->sent[] = $message;
        return $this->returnValue;
    }

    /**
     * @return MailMessage[]
     */
    public function sent(): array
    {
        return $this->sent;
    }

    public function count(): int
    {
        return count($this->sent);
    }

    public function clear(): void
    {
        $this->sent = [];
    }
}
