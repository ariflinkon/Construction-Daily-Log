import 'dart:typed_data';

import 'package:sitelog_core/sitelog_core.dart';

import 'src/messages.g.dart';

export 'src/messages.g.dart' show AppInfo, DeviceApi;

/// The key pair of this installation, in the Android Keystore or the Secure Enclave of the iPhone.
class KeystoreKey implements DeviceKey {
  final _api = DeviceApi();

  @override
  Future<String> public() async => base64Plain(await _api.publicKey());

  @override
  Future<String> sign(Uint8List message) async => base64Plain(plainSignature(await _api.sign(message)));

  @override
  Future<void> forget() => _api.forgetKey();
}

/// The two numbers of a DER signature, 32 bytes each.
Uint8List plainSignature(Uint8List der) {
  final out = Uint8List(64);
  // 30 length, then for each number: 02 length bytes. A P-256 signature is always shorter than 128 bytes.
  var at = 2;
  for (final end in [32, 64]) {
    final length = der[at + 1];
    var number = der.sublist(at + 2, at + 2 + length);
    if (number.length > 32) {
      number = number.sublist(number.length - 32);
    }
    out.setRange(end - number.length, end, number);
    at += 2 + length;
  }
  return out;
}
