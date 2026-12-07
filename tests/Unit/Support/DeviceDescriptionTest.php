<?php

declare(strict_types=1);

use App\Support\DeviceDescription;

const WINDOWS_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

const WINDOWS_EDGE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0';

const IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

const LINUX_FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:120.0) Gecko/20100101 Firefox/120.0';

const ANDROID_CHROME = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';

it('names the browser and platform the agent describes', function (string $agent, string $expected): void {
    expect(DeviceDescription::fromUserAgent($agent))->toBe($expected);
})->with([
    'chrome on windows' => [WINDOWS_CHROME, 'Chrome on Windows'],
    'edge on windows' => [WINDOWS_EDGE, 'Edge on Windows'],
    'safari on iphone' => [IPHONE_SAFARI, 'Safari on iPhone'],
    'firefox on linux' => [LINUX_FIREFOX, 'Firefox on Linux'],
    'chrome on android' => [ANDROID_CHROME, 'Chrome on Android'],
]);

it('prefers Edge before Chrome, because Edge also names Chrome', function (): void {
    expect(DeviceDescription::fromUserAgent(WINDOWS_EDGE))->toBe('Edge on Windows');
});

it('prefers iPhone before macOS, because iPhone also says Mac OS X', function (): void {
    expect(DeviceDescription::fromUserAgent(IPHONE_SAFARI))->toBe('Safari on iPhone');
});

it('falls back to whichever half the agent knows', function (string $agent, string $expected): void {
    expect(DeviceDescription::fromUserAgent($agent))->toBe($expected);
})->with([
    'browser only' => ['Chrome/120.0.0.0', 'Chrome'],
    'platform only' => ['Windows NT 10.0', 'Windows'],
]);

it('answers an empty agent with a calm label', function (?string $agent): void {
    expect(DeviceDescription::fromUserAgent($agent))->toBe('Unknown device');
})->with([
    'null' => [null],
    'empty' => [''],
    'blank' => ['   '],
    'unrecognised' => ['SomethingElse/1.0'],
]);
