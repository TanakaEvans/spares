<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** A value that belongs to a country, a shop or the chart of accounts is asked for, never typed into the code (docs/tasks/23, 19.11). */
class NoTypedInValuesTest extends TestCase
{
    private const ROOT = __DIR__.'/../../';

    /** @return list<string> "file:line text" */
    private function find(array $folders, string $files, string $pattern, array $allowed = []): array
    {
        $found = [];
        foreach (Finder::create()->files()->in(array_map(fn ($f) => self::ROOT.$f, $folders))->name($files) as $file) {
            $name = str_replace('\\', '/', substr(realpath($file->getPathname()), strlen(realpath(self::ROOT)) + 1));
            if (in_array($name, $allowed, true)) {
                continue;
            }
            foreach (explode("\n", $file->getContents()) as $n => $line) {
                if (preg_match($pattern, $line) && ! preg_match('#^\s*(//|\*|/\*|\{/\*)#', $line)) {
                    $found[] = "{$name}:".($n + 1).' '.trim(substr($line, 0, 140));
                }
            }
        }

        return $found;
    }

    public function test_account_numbers_are_in_one_place(): void
    {
        $this->assertSame([], $this->find(['app/Services', 'app/Http', 'app/Models', 'app/Fiscal'], '*.php', "/'(1110|1115|1120|1130|1210|1310|2110|2120|2210|2220|2310|2320|3150|3300|3400|4100|4300|4800|4900|5100|5300|6600|6950|6960)'/"),
            'Use App\Support\Books.');
    }

    public function test_rates_and_countries_are_asked_for(): void
    {
        $this->assertSame([], $this->find(['app/Services', 'app/Http', 'app/Models'], '*.php', '#(\*|/)\s*(1\.15|1\.155|0\.15|0\.155)\b|\b(15|15\.5)\s*/\s*(100|115)#', ['app/Services/LabelService.php']), 'Ask PricingService for the rate.');
        $this->assertSame([], $this->find(['app/Services', 'app/Http', 'app/Models'], '*.php', "/['\"](South Africa|Zimbabwe)['\"]/"), 'Ask CountryService.');
        $this->assertSame([], $this->find(['resources/js'], '/\.jsx?$/', "/['\"](South Africa|Zimbabwe)['\"]/"), 'Ask country() of lib/local.');
    }

    public function test_the_screens_write_money_numbers_and_days_as_the_shop_does(): void
    {
        $js = fn (string $pattern) => $this->find(['resources/js'], '/\.jsx?$/', $pattern, ['resources/js/lib/local.js']);
        $this->assertSame([], $js("/['\"]en-(ZA|ZW|US|GB)['\"]/"), 'Use place() of lib/local.');
        $this->assertSame([], $js('/new Date\(\)\.toISOString\(\)\.(slice|split)/'), 'Use today() of lib/local: this one is the day in London.');
        $this->assertSame([], $js('/[>`(\s]R\s?\$?\{(fmt|Number|money)/'), 'Use money() or MoneyDisplay.');
    }
}
