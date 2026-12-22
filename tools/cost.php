<?php

/*
 * Estimates what the AI costs for one log and what is left of each plan when a customer uses all of it.
 *   php tools/cost.php [taka per dollar] [price date]
 * The prompts, the schemas and the prices are the real ones of the app. The length of the answers is an assumption, listed
 * below. After the first real week, compare with Admin → Site Log → AI log, which shows the cost Google really counted.
 */

use App\Modules\Ai\Prompts;
use App\Modules\Ai\Schemas;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
(require __DIR__.'/../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$taka = (float) ($argv[1] ?? 124.7);                      // Bangladesh Bank, 17 December 2026
$date = $argv[2] ?? '2027-01-01';                         // Google's price from this day on
const PHOTO = 1120;                                       // tokens per photo at the default resolution
const SOUND = 32;                                         // tokens per second of sound

/** Google says about 4 Latin letters are a token. For Bangla 2 letters per token is assumed. */
$tokens = function (string $text): int {
    $bangla = preg_match_all('/[\x{0980}-\x{09FF}]/u', $text);

    return (int) ceil($bangla / 2 + (mb_strlen($text) - $bangla) / 4);
};
$prices = config('sitelog.settings.ai_prices');
$price = function (string $model, int $in, int $out) use ($prices, $date): float {
    $now = collect($prices[$model])->filter(fn ($p) => $p['from'] <= $date)->last();

    return ($in * $now['input'] + $out * $now['output']) / 1e6;
};
$asked = fn (string $prompt, ?array $schema): int => $tokens($prompt) + ($schema ? $tokens(json_encode($schema)) : 0);

/** @return array<string, float> dollars per step */
$log = function (float $minutes, int $photos) use ($asked, $price): array {
    $words = 660 * $minutes;                              // letters of Bangla spoken in a minute: 120 words
    $said = (int) ($words / 2);
    $steps = config('sitelog.settings.ai_steps');
    $rows = 6 + 4 * $minutes;                             // rows in the finished log
    $used = [
        'Recording to text' => ['transcribe', $asked(Prompts::transcribe([]), Schemas::transcribe()) + (int) ($minutes * 60 * SOUND), (int) ($said + 40 * 4 * $minutes + 400)],
        'Photo captions' => ['photos', $photos ? $asked(Prompts::photos([]), Schemas::photos()) + $photos * PHOTO : 0, $photos ? 120 * $photos + 300 : 0],
        'Writing the log' => ['extract', $asked(Prompts::extract(), Schemas::extract()) + $said * 2 + 100 * $photos, (int) (120 * $rows + 1000)],
        'Translation' => ['translate', $asked(Prompts::translate('en', []), Schemas::translate()) + (int) (40 * $rows), (int) (35 * $rows + 300)],
    ];

    return array_map(fn (array $u): float => $price($steps[$u[0]]['model'], $u[1], $u[2]), $used);
};

printf("1 USD = %.2f BDT, Google's prices of %s\n\nOne log, 3 minutes of voice and 6 photos:\n", $taka, $date);
foreach ($log(3, 6) as $step => $usd) {
    printf("  %-18s $%.4f\n", $step, $usd);
}
printf("  %-18s $%.4f = %.1f taka\n\n", 'Together', $one = array_sum($log(3, 6)), $one * $taka);

echo "Every plan at its full quota (all AI logs, all voice minutes, 6 photos a log). Payment fee 2.5% taken off, hosting and tax not.\n";
printf("%-10s %6s %7s %9s %11s %11s %11s\n", 'plan', 'logs', 'minutes', 'AI taka', '1 month', '6 months', '12 months');
$plans = ['Starter' => [30, 90, 499, 2690, 4790], 'Pro' => [150, 450, 1299, 7010, 12470], 'Business' => [500, 1500, 2499, 13490, 23990]];
foreach ($plans as $name => [$logs, $minutes, $month, $half, $year]) {
    $cost = $logs * array_sum($log($minutes / $logs, 6)) * $taka;
    printf('%-10s %6d %7d %9.0f', $name, $logs, $minutes, $cost);
    foreach ([$month, $half / 6, $year / 12] as $income) {
        $net = $income * 0.975;
        printf(' %5.0f %4.0f%%', $net - $cost, ($net - $cost) / $net * 100);
    }
    echo "\n";
}
echo "\nMost AI logs a month (3 minutes, 6 photos) that keep half of the income of the yearly price:\n";
foreach ($plans as $name => [, , , , $year]) {
    printf("  %-10s %d\n", $name, floor($year / 12 * 0.975 * 0.5 / ($one * $taka)));
}
