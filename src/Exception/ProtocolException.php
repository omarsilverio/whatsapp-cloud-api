<?php

declare(strict_types=1);

namespace Whatsapp\Exception;

/** Meta returned malformed JSON, invalid pagination, or a response outside configured limits. */
final class ProtocolException extends \RuntimeException
{
}
