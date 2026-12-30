<?php

namespace App\Exceptions;

/** A shop tried to change something that is not its own to change, or to go past our limit. */
class SettingLockedException extends DomainException
{
    public function __construct(private readonly string $key, private readonly string $say)
    {
        parent::__construct("Setting [{$key}] may not be changed: {$say}");
    }

    public function userMessage(): string
    {
        return $this->say;
    }

    public function context(): array
    {
        return ['key' => $this->key];
    }
}
