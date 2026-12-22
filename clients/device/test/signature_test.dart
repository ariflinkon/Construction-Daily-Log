import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_device/sitelog_device.dart';

void main() {
  test('both numbers get 32 bytes, whatever their length in DER', () {
    final long = [0, 200, ...List.filled(31, 7)];
    final short = [5, 6];
    final der = Uint8List.fromList([
      0x30,
      4 + long.length + short.length,
      2,
      long.length,
      ...long,
      2,
      short.length,
      ...short,
    ]);
    expect(plainSignature(der), [...long.sublist(1), ...List.filled(30, 0), 5, 6]);
  });
}
