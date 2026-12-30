<?php

use App\Models\Setting;
use App\Services\TaxFiles;
use App\Services\Usps;
use App\Support\Tax;
use Illuminate\Support\Facades\Http;

/** A boundary row: kind, ZIP and ZIP+4 range, county and city codes. */
function boundaryRow(string $kind, string $low, string $lowFour, string $high, string $highFour, string $county, string $city, string $ends = '29991231'): string
{
    $row = array_fill(0, 29, '');
    [$row[0], $row[1], $row[2]] = [$kind, '20200101', $ends];
    [$row[17], $row[18], $row[19], $row[20]] = [$low, $lowFour, $high, $highFour];
    [$row[22], $row[23], $row[24], $row[25]] = ['40', '40', $county, $city];

    return implode(',', $row);
}

function oklahomaFiles(): array
{
    $rates = tempnam(sys_get_temp_dir(), 'r');
    $areas = tempnam(sys_get_temp_dir(), 'b');
    file_put_contents($rates, "40,45,40,0.045,0.045,0.045,0.045,20200101,29991231\n40,00,027,0.00125,0.00125,0,0,20200101,29991231\n40,01,55000,0.04125,0.04125,0,0,20200101,29991231\n40,01,55000,0.09,0.09,0,0,20100101,20191231\n");
    file_put_contents($areas, implode("\n", [
        boundaryRow('Z', '73000', '', '73099', '', '027', ''),
        boundaryRow('4', '73099', '1000', '73099', '1999', '027', '55000'),
        boundaryRow('Z', '74000', '', '74000', '', '027', '55000', '20191231'),
    ])."\n");

    return [$rates, $areas];
}

test('tax for any address comes from the state\'s own files, and a rate written for the postal code still wins', function () {
    app(TaxFiles::class)->load('OK', ...oklahomaFiles());
    $at = fn (string $zip, array $more = []) => Tax::rate(['country' => 'US', 'region' => 'Oklahoma', 'postcode' => $zip] + $more);

    // Five digits give the lowest rate in the code; all nine, or the four found, the city's too.
    expect($at('73099'))->toBe(4.625)
        ->and($at('73099-1500'))->toBe(8.75)
        ->and($at('73099', ['zip4' => '1500']))->toBe(8.75)
        ->and($at('73099', ['zip4' => '2500']))->toBe(4.625)
        ->and($at('74000'))->toBe(0.0)
        ->and(Tax::rate(['country' => 'US', 'region' => 'TX', 'postcode' => '73099']))->toBe(0.0)
        ->and(Tax::charged())->toBeTrue();

    Setting::saveGroup('store', ['tax_rates' => [['country' => 'US', 'region' => 'OK', 'postcode' => '730', 'rate' => 7.0]]]);
    expect($at('73099'))->toBe(7.0);

    TaxFiles::forget('OK');
    expect($at('73099'))->toBe(7.0)->and(TaxFiles::states())->toBe([]);
});

test('the newest file posted is the one taken', function () {
    $listing = '<a href="OKR2027Q1NOV20.zip">OKR2027Q1NOV20.zip</a><a href="OKR2026Q4DEC15.zip">x</a><a href="OKR2027Q1DEC02.zip">y</a><a href="OKB2027Q4NOV01.zip">z</a>';

    expect(TaxFiles::newest($listing, 'OK', 'R'))->toBe('OKR2027Q1DEC02.zip')->and(TaxFiles::newest($listing, 'TN', 'R'))->toBeNull();
});

test('USPS is asked for its international price to another country', function () {
    Setting::saveGroup('usps', ['client_id' => 'a', 'secret' => 'b']);
    Setting::saveGroup('store', ['usps' => ['origin' => '73170', 'services' => [], 'abroad' => ['PRIORITY_MAIL_INTERNATIONAL', 'FIRST-CLASS_PACKAGE_INTERNATIONAL_SERVICE']] + Usps::BOX]);
    Http::fake([
        '*/oauth2/v3/token' => Http::response(['access_token' => 't']),
        '*/international-prices/v3/base-rates/search' => Http::response(['totalBasePrice' => 41.5]),
        '*/addresses/v3/address*' => Http::response(['address' => ['ZIPPlus4' => '1500']]),
    ]);
    // Eighty ounces is too heavy for a first class package.
    $book = (object) ['kind' => 'physical', 'weight' => 76, 'media_mail' => false, 'quantity' => 1];

    expect(app(Usps::class)->rates([$book], 'M5V 2T6', 'CA'))->toBe([['name' => 'USPS Priority Mail International', 'dollars' => 41.5]])
        ->and(app(Usps::class)->rates([$book], '73099', 'US'))->toBe([])
        ->and(app(Usps::class)->plus4('1 Main St', 'Yukon', 'OK', '73099'))->toBe('1500');
    Http::assertSent(fn ($request) => ($request['destinationCountryCode'] ?? null) === 'CA' && $request['originZIPCode'] === '73170' && ! isset($request['destinationZIPCode']));
});
