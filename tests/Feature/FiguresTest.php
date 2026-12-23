<?php

use App\Modules\Figures\Figures;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;

/** The value of a card, found by the words on it. */
function card(array $figure, string $label): mixed
{
    foreach ($figure['cards'] as $card) {
        if ($card['label'] === __("figures.cards.$label")) {
            return $card['value'];
        }
    }

    return "no card $label in ".implode(', ', array_column($figure['cards'], 'label'));
}

it('draws every figure for one project and for the company, in both languages, with all its words', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $w = works();
    $bad = [];
    foreach (['bn', 'en'] as $language) {
        $w['owner']->update(['locale' => $language]);
        $list = api($w['owner'], 'get', 'figures')->assertOk();
        expect(missingWords($list->content()))->toBe([]);
        foreach (Figures::ALL as $name => $what) {
            foreach ([$w['project']->id, null] as $project) {
                $answer = api($w['owner'], 'get', "figures/$name?".http_build_query(array_filter(['project_id' => $project])));
                if (! in_array($answer->status(), [200, 422], true) || ($project !== null && $answer->status() !== 200)) {
                    $bad[] = "$language $name ".($project === null ? 'all' : 'one').': '.$answer->status().' '.(isset($answer->exception) ? mb_substr($answer->exception->getMessage(), 0, 200).' '.basename($answer->exception->getFile()).':'.$answer->exception->getLine() : mb_substr($answer->content(), 0, 300));

                    continue;
                }
                foreach (missingWords($answer->content()) as $word) {
                    $bad[] = "$language $name: $word";
                }
                foreach ($answer->json('data.tables') ?? [] as $table) {
                    foreach ($table['rows'] as $row) {
                        foreach ($table['columns'] as $column) {
                            if (! array_key_exists($column['key'], $row)) {
                                $bad[] = "$name: row without {$column['key']}";
                            }
                        }
                    }
                }
            }
        }
    }
    expect(array_values(array_unique($bad)))->toBe([]);
});

it('adds up the same money everywhere', function () {
    $w = works();
    [$me, $site, $r] = [$w['owner'], $w['project'], $w['r']];
    $one = ['project_id' => $site->id];
    // Cash and bank together, as the books have it.
    $cash = figure($w, 'cashbook');
    expect((float) card($cash, 'cash_now'))->toBe(book($me, 'cash'));
    $profit = figure($w, 'profit', $one);
    expect((float) card($profit, 'cost'))->toBe(book($me, 'cost', project: $site->id));
    // The certified bill: 35,000 for the work, less 10% kept, 5% and 7.5% tax and the advance of 3,500.
    $bill = api($me, 'get', "records/{$r['bill']['id']}")->json('data');
    expect((float) $bill['amount'])->toBeGreaterThan(0);
    $dues = figure($w, 'dues', $one);
    expect($dues['tables'])->not->toBeEmpty();
    // 98 bags came in and 60 went out.
    $stock = figure($w, 'stock', $one)['tables'][0]['rows'];
    expect($stock)->toHaveCount(1)->and($stock[0]['qty'])->toEqual(38);
    // Two people came: a full day with two hours extra, and half a day.
    $wages = figure($w, 'wages', $one)['tables'][0];
    expect($wages['rows'])->toHaveCount(2)->and($wages['total']['wages'] ?? null)->toEqual(800 + 240 + 300);
    // The S-curve never goes down and ends at 100.
    $plan = figure($w, 's_curve', $one)['charts'][0]['series'][0]['values'];
    $sorted = $plan;
    sort($sorted);
    expect($plan)->toBe($sorted)->and((float) end($plan))->toBe(100.0);
});

it('never shows money to those who may not see it', function () {
    $w = works();
    $engineer = member($w['owner'], 'engineer', [$w['project']]);
    $names = array_column(api($engineer, 'get', 'figures')->assertOk()->json('data.figures'), 'name');
    expect($names)->toContain('project', 'todo', 's_curve')->not->toContain('profit', 'cashbook', 'compare', 'history');
    api($engineer, 'get', "figures/profit?project_id={$w['project']->id}")->assertForbidden();
    $seen = api($engineer, 'get', "figures/project?project_id={$w['project']->id}")->assertOk();
    foreach ($seen->json('data.cards') as $card) {
        expect($card['type'])->not->toBe('money');
    }
    $other = project($w['owner']);
    api($engineer, 'get', "figures/project?project_id={$other->id}")->assertNotFound();
});

it('gives every figure as PDF, Excel and CSV', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $w = works();
    foreach (Figures::ALL as $name => [6 => $wide]) {
        $query = "project_id={$w['project']->id}&language=en";
        $pdf = api($w['owner'], 'get', "figures/$name/file?format=pdf&$query");
        expect($pdf->getStatusCode())->toBe(200, "$name: ".mb_substr($pdf->exception?->getMessage() ?? '', 0, 300))->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
        $excel = api($w['owner'], 'get', "figures/$name/file?format=xlsx&$query");
        expect($excel->getStatusCode())->toBe(200, $name);
        api($w['owner'], 'get', "figures/$name/file?format=csv&$query")->assertOk();
    }
    $path = api($w['owner'], 'get', "figures/cashbook/file?format=xlsx&$query")->baseResponse->getFile()->getPathname();
    $reader = new Reader;
    $reader->open($path);
    $cells = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            array_push($cells, ...$row->toArray());
        }
    }
    expect($cells)->toContain(500000);
    $list = api($w['owner'], 'get', 'records-file?kind=expense')->assertOk()->baseResponse->getFile();
    expect($list->getSize())->toBeGreaterThan(2000);
});

it('writes books that balance for Tally', function () {
    $w = works();
    $day = now('Asia/Dhaka');
    $xml = api($w['owner'], 'get', 'books/tally?from='.$day->startOfMonth()->toDateString().'&to='.$day->toDateString())->assertOk()->getContent();
    $tree = simplexml_load_string($xml);
    $vouchers = $tree->xpath('//VOUCHER');
    expect(count($vouchers))->toBeGreaterThan(8);
    $ledgers = array_map(fn ($one): string => (string) $one['NAME'], $tree->xpath('//LEDGER'));
    foreach ($vouchers as $voucher) {
        $sum = 0;
        foreach ($voucher->xpath('.//*[LEDGERNAME]') as $entry) {
            $sum += (float) $entry->AMOUNT;
            expect((string) $entry->ISDEEMEDPOSITIVE)->toBe((float) $entry->AMOUNT < 0 ? 'Yes' : 'No')->and($ledgers)->toContain((string) $entry->LEDGERNAME);
        }
        expect(round($sum, 2))->toBe(0.0, (string) $voucher->asXML());
    }
});

it('packs a finished project into ZIP files', function () {
    $w = works();
    move($w['owner'], $w['r']['checklist'], 'approved');
    test()->actingAs($w['owner'])->post("/api/v1/records/{$w['r']['drawing']['id']}/files", ['file' => UploadedFile::fake()->createWithContent('s-101.jpg', jpeg())], ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $file = api($w['owner'], 'get', "projects/{$w['project']->id}/handover")->assertOk()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($file);
    $names = array_map(fn (int $n): string => $zip->getNameIndex($n), range(0, $zip->numFiles - 1));
    expect(implode(' ', $names))->toContain('drawing/')->toContain('.jpg')->toContain('checklist/')->toContain('.pdf');
});
