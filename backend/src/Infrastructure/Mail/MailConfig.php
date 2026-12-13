<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Core\Config;

/**
 * Objeto de valor con la configuración SMTP para el envío de correos.
 */
final class MailConfig
{
    public function __construct(
        public readonly bool $enabled,
        public readonly string $host,
        public readonly int $port,
        public readonly string $encryption,
        public readonly string $username,
        public readonly string $password,
        public readonly string $fromAddress,
        public readonly string $fromName
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        return new self(
            enabled: $config->mailEnabled,
            host: $config->mailHost,
            port: $config->mailPort,
            encryption: $config->mailEncryption,
            username: $config->mailUser,
            password: $config->mailPass,
            fromAddress: $config->mailFrom,
            fromName: $config->mailFromName
        );
    }

    public function isValidForSmtp(): bool
    {
        return $this->enabled
            && $this->host !== ''
            && $this->port >= 1
            && $this->port <= 65535
            && $this->username !== ''
            && $this->password !== ''
            && $this->fromAddress !== ''
            && in_array($this->encryption, ['tls', 'ssl'], true);
    }
}
