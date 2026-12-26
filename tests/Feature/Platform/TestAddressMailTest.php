<?php

use Illuminate\Support\Facades\Mail;
use Modules\Admin\Console\SeedTestData;

beforeEach(fn () => $this->sent = fn () => Mail::mailer('array')->getSymfonyTransport()->messages());

it('sends nothing to test addresses', function (string $address) {
    Mail::mailer('array')->raw('Hello', fn ($m) => $m->to($address)->subject('Test'));
    expect(($this->sent)())->toHaveCount(0);
})->with(['maya@'.SeedTestData::DOMAIN, 'a@university.example.test', 'A@EXAMPLE.TEST', 'a@site.invalid', 'a@localhost']);

it('still sends to everyone else', function (string $address) {
    Mail::mailer('array')->raw('Hello', fn ($m) => $m->to($address)->subject('Test'));
    expect(($this->sent)())->toHaveCount(1);
})->with(['ada@university.org', 'ada@mytest.org', 'test@contest.com', 'example@latest.edu']);

it('removes only the test address from a mixed message', function () {
    Mail::mailer('array')->raw('Hello', fn ($m) => $m->to(['ada@university.org', 'maya@example.test'])->cc('omar@example.test')->subject('Test'));
    $message = ($this->sent)()->sole()->getOriginalMessage();
    expect(array_map(fn ($a) => $a->getAddress(), $message->getTo()))->toBe(['ada@university.org'])->and($message->getCc())->toBe([]);
});
