<?php

namespace Modules\Notifications\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;

/** A notice whose button works for whoever has the link. Encrypted while it waits in the queue. */
class PrivateLinkNotice extends PlatformNotice implements ShouldBeEncrypted {}
