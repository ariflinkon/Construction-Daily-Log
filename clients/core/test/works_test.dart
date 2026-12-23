import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_core/sitelog_core.dart';

void main() {
  final bn = Texts('bn', 'bn'), en = Texts('en', 'en');

  test('values are shown the way people write them here', () {
    expect(show(en, 'money', 1250000.5), '12,50,000.5');
    expect(show(bn, 'qty', 120), '১২০');
    expect(show(en, 'percent', 12.5), '12.5%');
    expect(show(en, 'date', '2026-12-23'), '23 December 2026');
    expect(show(en, 'text', null), '—');
    expect(show(en, 'unit', 'bag'), 'bags');
    expect(
      show(
        en,
        'ref',
        'x',
        refs: {
          'x': {'title': 'Rahman Traders'},
        },
      ),
      'Rahman Traders',
    );
    // What a person typed keeps its own digits.
    expect(show(bn, 'text', 'C-12'), 'C-12');
    expect(taka(en, -1500), '−৳1,500');
    expect(shortSum(en, 250000, null), '2.5 lakh');
    expect(shortSum(en, 12000000, null), '1.2 crore');
  });

  test('the amount of a line is known while it is typed, in both digits', () {
    expect(lineSum('১০', '২.৫'), 25);
    expect(lineSum('10', ''), isNull);
    expect(lineSum('x', '2'), isNull);
  });

  test('the scale of a chart is round and holds every value', () {
    for (final (low, high) in [(0, 8835000), (0, 100), (-300, 1200), (0, 0), (0, 0.7)]) {
      final ticks = chartScale(low, high);
      expect(ticks.first, lessThanOrEqualTo(low));
      expect(ticks.last, greaterThanOrEqualTo(high));
      expect(ticks.length, inInclusiveRange(2, 7), reason: '$ticks');
    }
    expect(chartScale(0, 100), [0, 25, 50, 75, 100]);
  });

  test('concrete: 100 cft of 1:1.5:3', () {
    final need = concreteFor(100, '1:1.5:3', dry: 1.54, waste: 0, water: 0.5);
    // 154 cft dry over 5.5 parts is 28 cft for each part, and a bag is 1.25 cft.
    expect(need.exact, 22.4);
    expect(need.bags, 23);
    expect(need.sand, 42);
    expect(need.stone, 84);
    expect(need.water, 560);
  });

  test('a metre of 16 mm bar is 1.578 kg', () => expect(barWeight(16, 1), 1.578));

  test('a BOQ out of Excel: headings become groups, and lines without a quantity are counted', () {
    final read = boqRows(
      [
        ['Item', 'Description', 'Unit', 'Qty', 'Rate'],
        [null, 'RCC work', null, null, null],
        ['3.1', 'Column 1:2:4', 'cft', '1,000', 'Tk. 350'],
        ['3.2', 'Beam', '', 5, 10],
        [null, null, null, null, null],
      ],
      0,
      {'item_no': 0, 'about': 1, 'unit': 2, 'qty': 3, 'rate': 4},
    );
    expect(read.rows, [
      {'item_no': '3.1', 'group': 'RCC work', 'about': 'Column 1:2:4', 'unit': 'cft', 'qty': 1000, 'rate': 350},
    ]);
    expect(read.left, 1);
  });

  test('a plan starts before its first work and shows today', () {
    final span = planSpan(
      [
        RecordLine(const {
          'data': {'starts': '2026-12-01', 'ends': '2026-12-20'},
        }),
      ],
      [
        RecordLine(const {
          'data': {'date': '2027-01-31'},
        }),
      ],
      '2026-12-23',
    );
    expect(dateOfDay(span.from), '2026-11-28');
    expect(dateOfDay(span.from + span.days), '2027-02-14');
    expect([for (final one in span.months) one.date], ['2026-11-28', '2026-12-01', '2027-01-01', '2027-02-01']);
  });
}
