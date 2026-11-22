<?php

use App\Support\LogMasker;
use Tests\TestCase;

uses(TestCase::class);

test('log masker masks recipient email in production environment', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(LogMasker::maskEmail('hrd@company.co.id'))->toBe('h***@company.co.id')
        ->and(LogMasker::maskEmail('recruitment@techcorp.com'))->toBe('r***@techcorp.com')
        ->and(LogMasker::maskEmail('a@domain.com'))->toBe('a***@domain.com');
});

test('log masker keeps recipient email intact in local or testing environment', function () {
    app()->detectEnvironment(fn () => 'local');

    expect(LogMasker::maskEmail('hrd@company.co.id'))->toBe('hrd@company.co.id');
});

test('log masker handles null or malformed email gracefully', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(LogMasker::maskEmail(null))->toBe('')
        ->and(LogMasker::maskEmail(''))->toBe('')
        ->and(LogMasker::maskEmail('invalidemail'))->toBe('***');
});
