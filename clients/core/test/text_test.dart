import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:sitelog_core/sitelog_core.dart';

void main() {
  const bn = Texts('bn', 'bn');
  const en = Texts('en', 'en');

  test('numbers in both kinds of digits', () {
    expect(bn.amount(120000), '১,২০,০০০');
    expect(en.amount(12345678.5), '1,23,45,678.5');
    expect(en.amount(-999), '-999');
    expect(en.amount(1000.0), '1,000');
    expect(readNumber('১,২০,০০০.৫'), (value: 120000.5, good: true));
    expect(readNumber(' '), (value: null, good: true));
    for (final wrong in ['5 bags', '-3', '1.2.3', '.']) {
      expect(readNumber(wrong).good, isFalse, reason: wrong);
    }
  });

  test('dates are those of Bangladesh', () {
    expect(bn.date('2026-12-22'), '২২ ডিসেম্বর ২০২৬');
    expect(en.day('2026-12-22'), 'Tue, 22 Dec');
    expect(en.time('2026-12-21T19:30:00Z'), '22 Dec, 1:30 AM');
    expect(bn.time('2026-12-22T09:05:00Z'), '২২ ডিসেম্বর, ৩:০৫ দুপুর');
    expect(dayOf(DateTime.utc(2026, 12, 21, 18)), '2026-12-22');
    expect(dayOf(DateTime.utc(2026, 12, 21, 17, 59)), '2026-12-21');
  });

  test('names keep their digits, counts do not', () {
    expect(const Texts('bn', 'en').num_('৫'), '5');
    expect(bn.clock(125000), '২:০৫');
    expect(bn.bytes(3 * 1024 * 1024), '৩.০ MB');
  });

  test('the API client and the texts are as new as their source', () {
    final check = Process.runSync('dart', ['run', 'tool/generate.dart', 'check']);
    expect(check.exitCode, 0, reason: '${check.stderr}');
  });

  test('text can be read on every surface, in the light and in the dark', () {
    double light(Color color) => color.computeLuminance() + 0.05;
    double contrast(Color a, Color b) => light(a) > light(b) ? light(a) / light(b) : light(b) / light(a);
    for (final tones in [Tones.light, Tones.dark]) {
      for (final (front, backs) in [
        (
          tones.ink,
          [tones.paper, tones.sheet, tones.sunk, tones.noteWash, tones.gapWash, tones.stopWash, tones.goodWash],
        ),
        (tones.soft, [tones.paper, tones.sheet, tones.sunk, tones.noteWash]),
        (tones.teal, [tones.paper, tones.sheet, tones.noteWash]),
        (tones.onTeal, [tones.teal]),
        (tones.good, [tones.sheet, tones.goodWash]),
        (tones.gap, [tones.sheet, tones.gapWash]),
        (tones.stop, [tones.sheet, tones.stopWash]),
      ]) {
        for (final back in backs) {
          expect(contrast(front, back), greaterThanOrEqualTo(4.5), reason: '$front on $back');
        }
      }
      expect(contrast(tones.edge, tones.sheet), greaterThanOrEqualTo(3));
    }
    expect(contrast(Tones.onLime, Tones.lime), greaterThanOrEqualTo(4.5));
  });
}
