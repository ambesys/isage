<?php

namespace Modules\Profiles\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;

/** The value fits its type, and the member has not added it already. */
class IdentifierValue implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly ProfileItem $item) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $this->data['type'] ?? null;
        $label = is_string($type) ? (IdentifierTypes::person()->labels()[$type] ?? null) : null;
        if ($label === null || ! is_string($value)) {
            return; // the type field reports its own error
        }

        $normalised = IdentifierTypes::person()->normalise($type, $value);
        if ($normalised === null) {
            $fail("This does not look like a valid {$label}. Please check it for typing mistakes.");

            return;
        }

        $others = ProfileLink::query()->where('user_id', $this->item->user_id)->where('type', $type)
            ->when($this->item->exists, fn ($q) => $q->whereKeyNot($this->item->getKey()));

        if ((clone $others)->where('value_hash', hash('sha256', $normalised))->exists()) {
            $fail('You have already added this one.');
        } elseif (IdentifierTypes::person()->isSingle($type) && $others->exists()) {
            $fail("You can add only one {$label}. Edit or remove the one you have.");
        }
    }
}
