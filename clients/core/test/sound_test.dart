import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_core/sitelog_core.dart';

void main() {
  final whole = File('test/five_seconds.aac').readAsBytesSync();
  late Directory folder;
  setUp(() => folder = Directory.systemTemp.createTempSync('sound'));
  tearDown(() => folder.deleteSync(recursive: true));

  test('a stream in pieces of any size becomes files that join up without a gap', () {
    final random = Random(1);
    final files = <(File, int, int)>[];
    final writer = SoundWriter(
      next: () => File('${folder.path}/${files.length}.aac'),
      longest: const Duration(seconds: 2),
      onFile: (file, ms, bytes) => files.add((file, ms, bytes)),
    );
    for (var at = 0; at < whole.length;) {
      final end = min(whole.length, at + 1 + random.nextInt(700));
      writer.add(Uint8List.sublistView(whole, at, end));
      at = end;
    }
    writer
      ..close()
      ..close();
    expect(files, hasLength(3));
    expect(files.first.$2, inInclusiveRange(1900, 2000));
    expect([for (final (file, _, _) in files) ...file.readAsBytesSync()], whole);
    for (final (file, ms, bytes) in files) {
      expect(SoundWriter.mend(file), (ms: ms, bytes: bytes));
    }
  });

  test('noise before the first frame is left out', () {
    int? length;
    SoundWriter(
        next: () => File('${folder.path}/a'),
        longest: const Duration(minutes: 5),
        onFile: (_, _, bytes) => length = bytes,
      )
      ..add(Uint8List.fromList([1, 2, 255, 3]))
      ..add(whole)
      ..close();
    expect(length, whole.length);
  });

  test('a file that a crash cut short keeps its whole frames', () {
    final file = File('${folder.path}/cut.aac')..writeAsBytesSync(whole.sublist(0, whole.length - 5));
    final found = SoundWriter.mend(file)!;
    expect(found.ms, inInclusiveRange(4800, 5100));
    expect(file.lengthSync(), found.bytes);
    expect(found.bytes, lessThan(whole.length - 5));
    expect(SoundWriter.mend(File('${folder.path}/empty')..writeAsBytesSync([])), isNull);
    expect(SoundWriter.mend(File('${folder.path}/none')), isNull);
  });
}
