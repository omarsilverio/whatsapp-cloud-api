<?php

declare(strict_types=1);

namespace Whatsapp\Value;

/** A message template, including components and any newly introduced Meta fields. */
final class Template extends JsonObject
{
    /** Return the template Graph ID when requested in the fields projection. */
    public function id(): ?string
    {
        return $this->string('id');
    }
    /** Return the template name, shared by its language variants. */
    public function name(): ?string
    {
        return $this->string('name');
    }
    /** Return the language code. */
    public function language(): ?string
    {
        return $this->string('language');
    }
    /** Return Meta's current approval status without restricting future statuses. */
    public function status(): ?string
    {
        return $this->string('status');
    }
    /** Return Meta's assigned template category. */
    public function category(): ?string
    {
        return $this->string('category');
    }
}
