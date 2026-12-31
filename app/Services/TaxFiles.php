<?php

namespace App\Services;

use App\Support\Today;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Sales tax for any address, from the rate and boundary files each member state of the
 * Streamlined Sales Tax agreement publishes, free, every quarter. They are kept here, so a
 * buyer's address is not sent to anyone to be taxed.
 *
 * The layout is chapter 5 of the agreement's technology guide. Where only a five digit ZIP
 * code is known, the state's "Z" row applies, which carries the lowest rate in that code.
 */
class TaxFiles
{
    public const STATES = ['AR', 'GA', 'IA', 'IN', 'KS', 'KY', 'MI', 'MN', 'NC', 'ND', 'NE', 'NJ', 'NV', 'OH', 'OK', 'RI', 'SD', 'TN', 'UT', 'VT', 'WA', 'WI', 'WV', 'WY'];

    private const WHERE = 'https://www.streamlinedsalestax.org/ratesandboundry/';

    /** @return array<string, array{fetched: string, areas: int, rates: list<array{0: string, 1: string, 2: float, 3: string, 4: string}>}> */
    public static function states(): array
    {
        try {
            return Setting::group('taxfiles');
        } catch (Throwable) {
            return [];
        }
    }

    /** Whether tax is looked up for addresses in this state. */
    public static function covers(string $country, string $state): bool
    {
        return $country === 'US' && isset(self::states()[$state]);
    }

    /** The percent charged there today, or null when the files say nothing about the place. */
    public static function rate(string $state, string $zip, ?string $plus4 = null): ?float
    {
        $rates = self::states()[$state]['rates'] ?? null;

        if ($rates === null || ! preg_match('/^\d{5}$/', $zip)) {
            return null;
        }

        $today = Today::date()->format('Ymd');
        $plus4 = preg_match('/^\d{4}$/', (string) $plus4) ? $plus4 : null;
        $number = (int) ($zip.($plus4 ?? '0000'));
        $area = null;

        foreach ($plus4 ? ['4', 'Z'] : ['Z'] as $kind) {
            // Rows of one kind do not overlap, so the first that ends at or after it is the only one that can hold it.
            $found = DB::table('tax_areas')->where('state', $state)->where('kind', $kind)->where('high', '>=', $number)
                ->where('begins', '<=', $today)->where('ends', '>=', $today)->orderBy('high')->first();

            if ($found && $found->low <= $number) {
                $area = $found;
                break;
            }
        }

        if (! $area) {
            return null;
        }

        $total = 0.0;

        foreach (explode(' ', $area->codes) as $wanted) {
            [$type, $code] = explode(':', $wanted);

            foreach ($rates as [$its, $number_, $percent, $begins, $ends]) {
                // A county or city is told by its code; a special district by its kind too.
                if ($number_ === $code && ($type === '' || $its === $type) && $begins <= $today && $ends >= $today) {
                    $total += $percent;
                    break;
                }
            }
        }

        return round($total, 4);
    }

    /** Reads a state's two files, replacing what was held for it. @return array{areas: int, rates: int} */
    public function load(string $state, string $ratesFile, string $boundaryFile): array
    {
        $rates = [];

        foreach ($this->rows($ratesFile) as $row) {
            if (count($row) >= 9 && is_numeric($row[3]) && preg_match('/^\d{8}$/', $row[7])) {
                // Within the state; goods from the shop's own state are taxed at this one.
                $rates[] = [$row[1], $row[2], round((float) $row[3] * 100, 4), $row[7], $row[8]];
            }
        }

        if ($rates === []) {
            throw new RuntimeException(__('The rate file could not be read.'));
        }

        $areas = 0;

        DB::transaction(function () use ($state, $boundaryFile, &$areas) {
            DB::table('tax_areas')->where('state', $state)->delete();
            $batch = [];
            $today = Today::date()->format('Ymd');

            foreach ($this->rows($boundaryFile) as $row) {
                // Street-by-street rows are left out: a ZIP or ZIP+4 is what a buyer's address gives.
                if (count($row) < 26 || ! in_array($row[0], ['Z', '4'], true) || $row[2] < $today || ! ctype_digit($row[17]) || ! ctype_digit($row[19])) {
                    continue;
                }

                $codes = [];

                if ($row[23] !== '' && $row[23] !== '00') {
                    $codes[] = '45:'.$row[23];
                }

                if ($row[24] !== '') {
                    $codes[] = '00:'.str_pad($row[24], 3, '0', STR_PAD_LEFT);
                }

                if ($row[25] !== '') {
                    $codes[] = ':'.str_pad($row[25], 5, '0', STR_PAD_LEFT);
                }

                // Special districts follow, as source, code and kind of authority, up to twenty times.
                for ($at = 29; $at + 2 < count($row); $at += 3) {
                    if (trim($row[$at + 1]) !== '') {
                        $codes[] = trim($row[$at + 2]).':'.trim($row[$at + 1]);
                    }
                }

                $four = $row[0] === '4';
                $batch[] = [
                    'state' => $state, 'kind' => $row[0], 'begins' => $row[1], 'ends' => $row[2], 'codes' => mb_substr(implode(' ', $codes), 0, 500),
                    'low' => (int) ($row[17].($four ? str_pad($row[18], 4, '0', STR_PAD_LEFT) : '0000')),
                    'high' => (int) ($row[19].($four ? str_pad($row[20], 4, '0', STR_PAD_LEFT) : '9999')),
                ];
                $areas++;

                if (count($batch) === 500) {
                    DB::table('tax_areas')->insert($batch);
                    $batch = [];
                }
            }

            if ($batch) {
                DB::table('tax_areas')->insert($batch);
            }

            if ($areas === 0) {
                throw new RuntimeException(__('The boundary file could not be read.'));
            }
        });

        Setting::saveGroup('taxfiles', [$state => ['fetched' => now()->toDateString(), 'areas' => $areas, 'rates' => $rates]] + self::states());

        return ['areas' => $areas, 'rates' => count($rates)];
    }

    /** Gets the newest files the state has posted and reads them in. @return array{areas: int, rates: int} */
    public function fetch(string $state): array
    {
        if (! in_array($state, self::STATES, true)) {
            throw new RuntimeException(__('That state does not publish these files.'));
        }

        set_time_limit(0);
        $files = [];

        try {
            foreach (['rates' => ['Rates', 'R'], 'boundary' => ['Boundary', 'B']] as $key => [$folder, $letter]) {
                $name = self::newest(Http::timeout(60)->get(self::WHERE.$folder.'/')->throw()->body(), $state, $letter)
                    ?? throw new RuntimeException(__('No file for that state is posted just now.'));
                $files[$key] = tempnam(sys_get_temp_dir(), 'tax');
                Http::timeout(600)->sink($files[$key])->get(self::WHERE.$folder.'/'.$name)->throw();
            }

            return $this->load($state, $files['rates'], $files['boundary']);
        } finally {
            array_map(fn (string $file) => @unlink($file), $files);
        }
    }

    /** The newest file in a listing: by the quarter it is for, then by when it was posted. */
    public static function newest(string $listing, string $state, string $letter): ?string
    {
        preg_match_all('~(?<![A-Z])'.$state.$letter.'(\d{4})Q([1-4])([A-Z]{3})(\d{1,2})\.(?:zip|csv)~i', $listing, $found, PREG_SET_ORDER);
        $best = null;
        $latest = '';

        foreach ($found as [$name, $year, $quarter, $month, $day]) {
            $number = array_search(strtoupper($month), ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'], true) + 1;
            // A file for January is posted late the year before.
            $posted = (int) $year - ($number > (int) $quarter * 3 ? 1 : 0);
            $order = sprintf('%s%s%04d%02d%02d', $year, $quarter, $posted, $number, $day);

            if (strcmp($order, $latest) > 0) {
                [$best, $latest] = [$name, $order];
            }
        }

        return $best;
    }

    public static function forget(string $state): void
    {
        DB::table('tax_areas')->where('state', $state)->delete();
        Setting::saveGroup('taxfiles', array_diff_key(self::states(), [$state => true]));
    }

    /** Rates change by the quarter: files got before this one began are got again, at most once a day. */
    public function refresh(): void
    {
        $quarter = CarbonImmutable::now()->startOfQuarter()->toDateString();

        foreach (self::states() as $state => $held) {
            if ($held['fetched'] < $quarter && Cache::add("tax-files:$state", 1, now()->addDay())) {
                try {
                    $this->fetch($state);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /** @return \Generator<int, list<string>> the lines of a CSV file, zipped or not */
    private function rows(string $file): \Generator
    {
        $zip = new ZipArchive;
        $zipped = file_get_contents($file, false, null, 0, 2) === 'PK' && $zip->open($file) === true;
        $handle = $zipped ? $zip->getStream($zip->getNameIndex(0)) : fopen($file, 'r');

        if (! $handle) {
            throw new RuntimeException(__('The rate file could not be read.'));
        }

        try {
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                yield array_map(fn ($cell) => trim((string) $cell), $row);
            }
        } finally {
            fclose($handle);
            $zipped && $zip->close();
        }
    }
}
