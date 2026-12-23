import 'dart:async';
import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

/// Real letters instead of boxes, so a text that does not fit is seen.
Future<void> testExecutable(FutureOr<void> Function() tests) async {
  TestWidgetsFlutterBinding.ensureInitialized();
  final fonts = jsonDecode(await rootBundle.loadString('FontManifest.json')) as List;
  for (final font in fonts.cast<Map<String, dynamic>>()) {
    final loader = FontLoader(font['family'] as String);
    for (final file in (font['fonts'] as List).cast<Map<String, dynamic>>()) {
      loader.addFont(rootBundle.load(file['asset'] as String));
    }
    await loader.load();
  }
  await tests();
}
