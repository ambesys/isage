<?php

namespace Modules\Profiles\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Profiles\Support\PhoneNumber;

/** An e-mail address or phone number is well formed. An office address is free text. */
class ContactValue implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly ?string $country) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }
        $type = $this->data['type'] ?? null;
        if ($type === 'phone' && PhoneNumber::normalise($value, $this->country) === null) {
            $fail('This does not look like a valid phone number. Start with + and the country code, for example +44 20 7946 0958.');
        } elseif ($type === 'email' && filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
            $fail('This does not look like a valid e-mail address.');
        }
    }
}
