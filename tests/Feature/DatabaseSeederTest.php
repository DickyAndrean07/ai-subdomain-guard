<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->originalPasswords = [
        'OPERATOR_PASSWORD' => [$_ENV['OPERATOR_PASSWORD'] ?? null, $_SERVER['OPERATOR_PASSWORD'] ?? null],
        'OPERATOR_DICKY_PASSWORD' => [$_ENV['OPERATOR_DICKY_PASSWORD'] ?? null, $_SERVER['OPERATOR_DICKY_PASSWORD'] ?? null],
        'OPERATOR_BAGUS_PASSWORD' => [$_ENV['OPERATOR_BAGUS_PASSWORD'] ?? null, $_SERVER['OPERATOR_BAGUS_PASSWORD'] ?? null],
    ];
    unset($_ENV['OPERATOR_PASSWORD'], $_SERVER['OPERATOR_PASSWORD']);
});

afterEach(function () {
    foreach ($this->originalPasswords as $key => [$env, $server]) {
        if ($env === null) {
            unset($_ENV[$key]);
        } else {
            $_ENV[$key] = $env;
        }
        if ($server === null) {
            unset($_SERVER[$key]);
        } else {
            $_SERVER[$key] = $server;
        }
    }
});

it('rejects missing or blank passwords without changing existing users or creating new ones', function ($dicky, $bagus) {
    $existing = User::factory()->create([
        'email' => 'dicky@diskominfo.local',
        'name' => 'Existing operator',
        'password' => Hash::make('existing-test-password'),
    ]);
    $original = $existing->fresh()->getAttributes();
    $_ENV['OPERATOR_DICKY_PASSWORD'] = $dicky;
    $_ENV['OPERATOR_BAGUS_PASSWORD'] = $bagus;
    $_SERVER['OPERATOR_DICKY_PASSWORD'] = $dicky;
    $_SERVER['OPERATOR_BAGUS_PASSWORD'] = $bagus;
    config()->set('operators', require base_path('config/operators.php'));

    $exception = null;
    try {
        $this->seed(DatabaseSeeder::class);
    } catch (RuntimeException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(RuntimeException::class);
    expect($exception->getMessage())->not->toContain('valid-test-password');
    expect($existing->fresh()->getAttributes())->toBe($original);
    expect(User::count())->toBe(1);
})->with([
    ['', 'valid-test-password'],
    ['valid-test-password', ''],
    ['   ', 'valid-test-password'],
    ['valid-test-password', '   '],
    ['(null)', 'valid-test-password'],
    ['valid-test-password', '(null)'],
]);

it('creates and updates operators using both supplied passwords', function () {
    User::factory()->create(['email' => 'dicky@diskominfo.local']);
    $_ENV['OPERATOR_DICKY_PASSWORD'] = 'dicky-test-secret';
    $_ENV['OPERATOR_BAGUS_PASSWORD'] = 'bagus-test-secret';
    $_SERVER['OPERATOR_DICKY_PASSWORD'] = 'dicky-test-secret';
    $_SERVER['OPERATOR_BAGUS_PASSWORD'] = 'bagus-test-secret';
    config()->set('operators', require base_path('config/operators.php'));

    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(2);
    expect(Hash::check('dicky-test-secret', User::where('email', 'dicky@diskominfo.local')->firstOrFail()->password))->toBeTrue();
    expect(Hash::check('bagus-test-secret', User::where('email', 'bagus@diskominfo.local')->firstOrFail()->password))->toBeTrue();
});

it('creates generic operator account when only OPERATOR_PASSWORD is supplied', function () {
    unset($_ENV['OPERATOR_DICKY_PASSWORD'], $_SERVER['OPERATOR_DICKY_PASSWORD'], $_ENV['OPERATOR_BAGUS_PASSWORD'], $_SERVER['OPERATOR_BAGUS_PASSWORD']);
    $_ENV['OPERATOR_PASSWORD'] = 'operator-test-secret';
    $_SERVER['OPERATOR_PASSWORD'] = 'operator-test-secret';
    config()->set('operators', require base_path('config/operators.php'));

    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(1);
    $operator = User::where('email', 'operator@diskominfo.local')->firstOrFail();
    expect($operator->name)->toBe('Operator Diskominfo')
        ->and(Hash::check('operator-test-secret', $operator->password))->toBeTrue();
});
