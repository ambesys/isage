<?php

namespace Modules\Notifications\Notifications;

/**
 * General-purpose branded notification. Modules pass already-safe strings;
 * the brand is added when the message is rendered.
 */
class PlatformNotice extends BrandedNotification
{
    /**
     * @param  array<int, string>  $noticeLines
     */
    public function __construct(
        public readonly string $noticeType,
        public readonly string $noticeTitle,
        public readonly array $noticeLines,
        public readonly ?string $noticeActionText = null,
        public readonly ?string $noticeActionUrl = null,
    ) {
        parent::__construct();
    }

    public function type(): string
    {
        return $this->noticeType;
    }

    public function title(): string
    {
        return $this->noticeTitle;
    }

    public function lines(): array
    {
        return $this->noticeLines;
    }

    public function actionText(): ?string
    {
        return $this->noticeActionText;
    }

    public function actionUrl(): ?string
    {
        return $this->noticeActionUrl;
    }
}
