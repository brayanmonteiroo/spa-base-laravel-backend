<?php

declare(strict_types=1);

it('usa o database isolado spa_base_test', function (): void {
    expect(config('app.env'))->toBe('testing');

    expect(config('database.default'))->toBe('pgsql');
    expect(config('database.connections.pgsql.database'))->toBe('spa_base_test');
    expect(config('database.connections.pgsql.database'))->not->toBe('spa_base');

    expect(config('session.driver'))->toBe('array');
    expect(config('cache.default'))->toBe('array');
    expect(config('queue.default'))->toBe('sync');
    expect(config('mail.default'))->toBe('array');
});
