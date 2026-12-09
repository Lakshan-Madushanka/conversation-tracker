<?php

declare(strict_types=1);

use App\Support\SafeIntendedUrl;
use Illuminate\Http\Request;

/** The address the learner is standing on when the return target is read. */
function intendedRequest(): Request
{
    return Request::create('https://app.test/login');
}

it('keeps an address that stays inside the app', function (string $intended, ?string $expected): void {
    expect(SafeIntendedUrl::resolve(intendedRequest(), $intended))->toBe($expected);
})->with([
    'a plain path' => ['/sessions', '/sessions'],
    'a path with a query and a fragment' => ['/sessions?page=2#note-4', '/sessions?page=2#note-4'],
    'its own address written in full' => ['https://app.test/settings/profile', '/settings/profile'],
    'its own address over the other scheme' => ['http://app.test/progress', '/progress'],
]);

it('refuses an address that would leave the app', function (string $intended): void {
    expect(SafeIntendedUrl::resolve(intendedRequest(), $intended))->toBeNull();
})->with([
    'nothing' => [''],
    'only spaces' => ['   '],
    'another site' => ['https://evil.example/collect'],
    'a host that starts like this one' => ['https://app.test.evil.example/sessions'],
    'another scheme on this host' => ['ftp://app.test/sessions'],
    'a protocol-relative address' => ['//evil.example/sessions'],
    'a backslash relative address' => ['/\\evil.example/sessions'],
    'a scheme with no host' => ['javascript:alert(1)'],
    'a host with no path' => ['app.test'],
    'a header line break' => ["/sessions\r\nSet-Cookie: stolen=1"],
    'a null byte' => ["/sessions\0evil"],
]);
