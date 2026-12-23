import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';

import 'package:crypto/crypto.dart';

typedef Json = Map<String, dynamic>;

final _random = Random.secure();

Uint8List randomBytes(int count) => Uint8List.fromList([for (var n = 0; n < count; n++) _random.nextInt(256)]);

/// base64url without the filling at the end, as the API and OAuth want it.
String base64Plain(List<int> bytes) => base64Url.encode(bytes).replaceAll('=', '');

String sha256Hex(List<int> bytes) => sha256.convert(bytes).toString();

/// A UUIDv7: made here, without asking the server, and still in the order of time.
String newId() {
  final bytes = randomBytes(16);
  final now = DateTime.now().millisecondsSinceEpoch;
  for (var n = 0; n < 6; n++) {
    bytes[n] = now ~/ pow(2, 8 * (5 - n)) & 255;
  }
  bytes[6] = bytes[6] & 0x0f | 0x70;
  bytes[8] = bytes[8] & 0x3f | 0x80;
  final hex = [for (final byte in bytes) byte.toRadixString(16).padLeft(2, '0')].join();
  return [
    hex.substring(0, 8),
    hex.substring(8, 12),
    hex.substring(12, 16),
    hex.substring(16, 20),
    hex.substring(20),
  ].join('-');
}

Json copyOf(Json json) => jsonDecode(jsonEncode(json)) as Json;

/// Same content, whatever the order of the keys. 5 and 5.0 are the same number.
bool same(Object? a, Object? b) {
  if (a is Map && b is Map) {
    return a.length == b.length && a.keys.every((key) => b.containsKey(key) && same(a[key], b[key]));
  }
  if (a is List && b is List) {
    return a.length == b.length && Iterable<int>.generate(a.length).every((n) => same(a[n], b[n]));
  }
  return a == b;
}

/// Days are in Bangladesh, wherever the phone thinks it is. It has no summer time.
const dhaka = Duration(hours: 6);

String dayOf(DateTime at) => at.toUtc().add(dhaka).toIso8601String().substring(0, 10);
