<?php

declare(strict_types=1);

namespace Whatsapp\Exception;

/** A network or HTTP transport failure; no request, token or original exception is retained. */
final class TransportException extends \RuntimeException
{
}
