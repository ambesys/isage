<?php

use Illuminate\Support\Facades\DB;

it('keeps dates in UTC, whatever the clock of the database server says', function () {
    expect(config('database.connections.mysql.timezone'))->toBe('+00:00');
    if (DB::getDriverName() === 'mysql') {
        expect(DB::scalar('select @@session.time_zone'))->toBe('+00:00');
    }
});
