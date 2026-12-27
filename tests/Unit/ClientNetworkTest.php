<?php

use Modules\Shared\Support\ClientNetwork;

it('groups IPv6 by /64 and keeps IPv4 addresses apart', function (?string $ip, string $key) {
    expect(ClientNetwork::network($ip))->toBe($key);
})->with([
    ['192.0.2.7', '192.0.2.7'],
    ['::ffff:192.0.2.7', '192.0.2.7'],
    ['2001:db8:1:2:3:4:5:6', '2001:db8:1:2::/64'],
    ['2001:0DB8:0001:0002::1', '2001:db8:1:2::/64'],
    ['2001:db8:1:3::1', '2001:db8:1:3::/64'],
    ['not-an-ip', 'not-an-ip'],
    [null, ''],
]);
