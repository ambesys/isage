@include('errors.page', [
    'code' => 429,
    'scene' => 'wait',
    'title' => 'Too many requests',
    'message' => ($wait = (int) ($exception->getHeaders()['Retry-After'] ?? 0)) > 0 ? 'Please try again in '.($wait > 90 ? ceil($wait / 60).' minutes.' : $wait.' seconds.') : 'Please wait a little and try again.',
    'links' => [],
])
