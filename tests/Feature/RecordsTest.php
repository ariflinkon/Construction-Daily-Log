<?php

use App\Modules\Records\Kinds;
use Illuminate\Routing\Middleware\ThrottleRequests;

it('keeps one of every kind, and works out the sums', function (): void {
    ['owner' => $me, 'project' => $site, 'r' => $r] = works();
    expect(array_values(array_unique(array_column($r, 'kind'))))->toEqualCanonicalizing(Kinds::names());

    // Attendance: 800 + 2 × 120, and half of 600.
    expect($r['attendance']['amount'])->toEqual(1340)->and($r['attendance']['data']['days'])->toEqual(1.5);
    expect(book($me, 'party', $r['worker']['id']))->toEqual(840.0);
    // Goods: 98 × 510 + 500. Sixty bags leave at the average price.
    expect($r['grn']['amount'])->toEqual(50480)->and(book($me, 'stock', $r['item']['id'], column: 'qty'))->toEqual(38.0)->and(book($me, 'stock', $r['item']['id']))->toEqual(19380.0);
    // Subcontractor: 25,000 less 5% kept and 5% tax, and 20,000 paid.
    expect($r['subbill']['amount'])->toEqual(22500)->and(book($me, 'party', $r['sub']['id']))->toEqual(2500.0)->and(book($me, 'retention_held', $r['sub']['id']))->toEqual(1250.0);
    // The client's bill: 35,000 less 10%, 5%, 7.5% and 3,500 of the advance.
    expect($r['bill']['amount'])->toEqual(23625)->and($r['bill']['data']['retention_amount'])->toEqual(3500);
    expect($r['invoice']['amount'])->toEqual(23000)->and($r['price_adjustment']['amount'])->toEqual(1750);
    // Bank: 500,000 − 50,000 + 500,000 − 100 + 200,000 − 20,000. The cheque is not cleared yet.
    expect(book($me, 'cash', $r['bank']['id']))->toEqual(1129900.0);
    // Measured: 8 × 1.5 × 1 × 10 − 20. Steel: 230.4 m × 16² ÷ 162.2.
    expect($r['measurement']['data']['total'])->toEqual(100)->and($r['rebar']['data']['weight'])->toEqual(363.64)->and($r['rebar']['data']['total'])->toEqual(381.822);
    // (18 × 520 + 9,000) × 1.05 × 1.10 ÷ 100
    expect($r['rate_analysis']['data']['rate'])->toEqual(212.06);
    expect($r['contract']['data']['ends'])->toBe('2027-09-30')->and($r['activity2']['data']['starts'])->toBe('2026-12-21')->and($r['checklist']['data']['not_right'])->toBe(1);
    expect(api($me, 'get', "records/{$r['activity']['id']}")->json('data.data.progress'))->toEqual(25)->and(api($me, 'get', "records/{$r['unit']['id']}")->json('data.status'))->toBe('sold');
});

it('draws the paper of every kind that has one, in both languages', function (): void {
    test()->withoutMiddleware(ThrottleRequests::class);
    ['owner' => $me, 'r' => $r] = works();
    foreach ($r as $record) {
        if (Kinds::get($record['kind'])['pdf'] === null) {
            api($me, 'get', "records/{$record['id']}/pdf")->assertNotFound();

            continue;
        }
        foreach (['bn', 'en'] as $language) {
            $answer = api($me, 'get', "records/{$record['id']}/pdf?language=$language");
            expect($answer->status())->toBe(200, $record['kind'])->and(substr($answer->getContent(), 0, 5))->toBe('%PDF-');
        }
    }
});
