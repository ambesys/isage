<?php

namespace Modules\Platform\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Enums\SettingType;
use Modules\Platform\Events\SettingsUpdated;
use Modules\Platform\Models\BrandAsset;
use Modules\Platform\Models\PlatformSetting;

/**
 * Read/write access to DB-driven platform settings (brand, contact, policy…).
 *
 * Values are resolved as: DB value → definition default (config/platform.php).
 * Only the stored values are cached, as one entry that every write flushes. The
 * defaults come from the running release, so a new setting works straight away.
 */
class Settings
{
    public const CACHE_KEY = 'platform.settings.v3';

    /** Read by releases before v3. Flushed too, so going back to one shows current values. */
    private const OLD_CACHE_KEY = 'platform.settings.v2';

    /** @var array<string, mixed>|null per-request memo */
    private ?array $resolved = null;

    public function __construct(private readonly Cache $cache) {}

    /** @return array<string, array<string, mixed>> */
    public function definitions(): array
    {
        return config('platform.settings', []);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->definitions());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $this->resolved = $cached + $this->defaults();
        }

        $stored = $this->load();
        $values = ($stored ?? []) + $this->defaults();

        // Only cache once the DB was actually readable; during the very first
        // migration the table does not exist yet and we fall back to defaults.
        if ($stored !== null) {
            $this->cache->forever(self::CACHE_KEY, $stored);
            $this->rememberBrandOffline((string) ($values['brand.name'] ?? ''));
        }

        return $this->resolved = $values;
    }

    /**
     * Keeps the brand name in a small file for the 500 and 503 pages, which must
     * work without the database or cache. Failing to write never breaks a request.
     */
    private function rememberBrandOffline(string $name): void
    {
        $file = (string) config('platform.offline_brand_file');

        if ($file !== '' && $name !== offline_brand_name()) {
            rescue(fn () => app('files')->replace($file, $name), report: false);
        }
    }

    /**
     * Settings flagged public — safe to send to the browser.
     *
     * @return array<string, mixed>
     */
    public function public(): array
    {
        return collect($this->all())
            ->filter(fn ($value, $key) => (bool) ($this->definitions()[$key]['public'] ?? false))
            ->all();
    }

    /**
     * All settings in a group, keyed without the group prefix.
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $prefix = $group.'.';

        return collect($this->all())
            ->filter(fn ($value, $key) => str_starts_with($key, $prefix))
            ->mapWithKeys(fn ($value, $key) => [substr($key, strlen($prefix)) => $value])
            ->all();
    }

    /**
     * Validate and store one or more settings.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function set(array $values, ?int $actorUserId = null): void
    {
        $errors = [];
        foreach ($values as $key => $value) {
            if ($message = $this->validate($key, $value)) {
                $errors[$key] = $message;
            } elseif (filter_var($value, FILTER_VALIDATE_BOOL) && ! $this->get($key) && $this->isMissingKeys($key)) {
                $errors[$key] = 'The keys for this are not in the server settings (.env) yet.';
            }
        }

        [$from, $until] = array_map(fn (string $key) => (string) (array_key_exists($key, $values) ? $values[$key] : $this->get($key)), ['announcement.starts_on', 'announcement.ends_on']);
        if (array_intersect_key($values, ['announcement.starts_on' => 1, 'announcement.ends_on' => 1]) !== [] && $from !== '' && $until !== '' && $until < $from) {
            $errors['announcement.ends_on'] ??= 'Must not be before the first day.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $before = $this->all();

        foreach ($values as $key => $value) {
            $definition = $this->definitions()[$key];
            $type = SettingType::from($definition['type']);

            PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'group' => strtok($key, '.'),
                    'type' => $type->value,
                    'value' => $type->serialize($value),
                    'is_public' => (bool) ($definition['public'] ?? false),
                    'updated_by' => $actorUserId,
                ],
            );
        }

        $this->flush();

        $changes = [];
        foreach (array_keys($values) as $key) {
            $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $this->get($key)];
        }

        SettingsUpdated::dispatch($changes, $actorUserId);
    }

    public function flush(): void
    {
        $this->resolved = null;
        $this->cache->forget(self::CACHE_KEY);
        $this->cache->forget(self::OLD_CACHE_KEY);
    }

    /** @return array<string, string> uploaded brand images only, by kind */
    public function uploadedAssets(): array
    {
        return $this->get('__assets', []);
    }

    /** @return array<string, string> uploaded brand images, with the built-in ones for the rest */
    public function assets(): array
    {
        $uploaded = $this->uploadedAssets();
        $builtIn = array_filter((array) config('platform.brand_files'));

        // Never mix versions of two different logos.
        if (isset($uploaded['logo_light'])) {
            $builtIn = array_diff_key($builtIn, array_flip(BrandAsset::MADE_FROM_LOGO));
        }

        return $uploaded + array_map(fn (string $file) => asset($file), $builtIn);
    }

    public function assetUrl(string $kind): ?string
    {
        return $this->assets()[$kind] ?? null;
    }

    /** Whether a setting needs keys from .env that are not all there. Without them it does nothing. */
    public function isMissingKeys(string $key): bool
    {
        return ! self::filled($this->definitions()[$key]['needs'] ?? []);
    }

    /** @return array<string, bool> name => set. Never the value, or anything about it. */
    public function secrets(): array
    {
        return array_map(self::filled(...), (array) config('platform.secrets'));
    }

    /** @param array<int, string> $configKeys */
    private static function filled(array $configKeys): bool
    {
        return collect($configKeys)->every(fn (string $key) => filled(config($key)));
    }

    /** @return array{text: string, url: string|null, link: string}|null the announcement, if there is one today */
    public function announcement(): ?array
    {
        ['text' => $text, 'link_url' => $url, 'link_text' => $link, 'starts_on' => $from, 'ends_on' => $until] = array_map(strval(...), $this->group('announcement'));
        $today = now('UTC')->toDateString();

        if ($text === '' || ($from !== '' && $today < $from) || ($until !== '' && $today > $until)) {
            return null;
        }

        return ['text' => $text, 'url' => $url ?: null, 'link' => $link ?: 'Read more'];
    }

    /** Whether a list such as "researchers" is open. Anything that is not a list is always open. */
    public function directoryOpen(string $path): bool
    {
        return $this->get('directories.'.strtok(trim($path, '/'), '/')) !== false;
    }

    /** Returns an error message, or null when the value is valid. */
    public function validate(string $key, mixed $value): ?string
    {
        if (! $this->has($key)) {
            return "Unknown setting [{$key}].";
        }

        $definition = $this->definitions()[$key];
        $type = SettingType::from($definition['type']);

        // Blank form fields arrive as null (ConvertEmptyStringsToNull).
        if (($definition['optional'] ?? false) && ($value === null || $value === '')) {
            return null;
        }

        $error = match ($type) {
            SettingType::String => is_scalar($value) && trim((string) $value) !== '' && mb_strlen((string) $value) <= 255
                ? null : 'Must be a non-empty text of at most 255 characters.',
            SettingType::Text => is_scalar($value) && mb_strlen((string) $value) <= 5000
                ? null : 'Must be text of at most 5000 characters.',
            SettingType::Bool => is_bool($value) || in_array($value, [0, 1, '0', '1'], true)
                ? null : 'Must be true or false.',
            SettingType::Int => filter_var($value, FILTER_VALIDATE_INT) !== false
                ? null : 'Must be a whole number.',
            SettingType::Email => filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                ? null : 'Must be a valid e-mail address.',
            SettingType::Url => filter_var($value, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', (string) $value)
                ? null : 'Must be a valid http(s) URL.',
            SettingType::Color => is_string($value) && ColorContrast::isHex($value)
                ? null : 'Must be a hex colour like #18284A.',
            SettingType::Date => is_string($value) && ($date = date_create_immutable_from_format('!Y-m-d', $value)) && $date->format('Y-m-d') === $value
                ? null : 'Must be a date.',
        };

        if ($error !== null) {
            return $error;
        }

        if (isset($definition['pattern']) && ! preg_match($definition['pattern'], (string) $value)) {
            return 'Has an invalid format.';
        }

        if (isset($definition['options']) && ! array_key_exists((string) $value, $definition['options'])) {
            return 'Choose one of the options.';
        }

        if (isset($definition['max_length']) && mb_strlen((string) $value) > $definition['max_length']) {
            return "Must be at most {$definition['max_length']} characters.";
        }

        if (isset($definition['min']) && (int) $value < $definition['min']) {
            return "Must be at least {$definition['min']}.";
        }

        if (isset($definition['max']) && (int) $value > $definition['max']) {
            return "Must be at most {$definition['max']}.";
        }

        if (isset($definition['min_contrast_on_white'])) {
            $ratio = ColorContrast::ratio($value, '#FFFFFF');
            if ($ratio < $definition['min_contrast_on_white']) {
                return sprintf(
                    'Contrast with white text is %.2f:1; at least %.1f:1 is required for accessibility.',
                    $ratio,
                    $definition['min_contrast_on_white'],
                );
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return array_map(fn (array $definition) => $definition['default'] ?? null, $this->definitions()) + ['__assets' => []];
    }

    /** @return array<string, mixed>|null the stored values only; null when the database cannot be read */
    private function load(): ?array
    {
        try {
            $values = [];
            foreach (PlatformSetting::query()->get(['key', 'type', 'value']) as $row) {
                if ($this->has($row->key)) {
                    $values[$row->key] = SettingType::from($row->type)->cast($row->value);
                }
            }
            $values['__assets'] = BrandAsset::query()->get()
                ->mapWithKeys(fn (BrandAsset $asset) => [$asset->kind => $asset->url()])
                ->all();

            return $values;
        } catch (QueryException) {
            return null;
        }
    }
}
