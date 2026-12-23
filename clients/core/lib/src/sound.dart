import 'dart:io';
import 'dart:typed_data';

/// Cuts a stream of AAC with ADTS headers into files at the edges of its frames. A long recording goes on in the next
/// file without losing a sound, and a file that a crash cut short plays up to its last whole frame.
class SoundWriter {
  SoundWriter({required this.next, required this.longest, this.onFile});

  /// The file for the next piece.
  final File Function() next;

  /// Longest length of one file.
  final Duration longest;

  /// A file is full or the recording is over.
  final void Function(File file, int ms, int bytes)? onFile;

  static const _rates = [96000, 88200, 64000, 48000, 44100, 32000, 24000, 22050, 16000, 12000, 11025, 8000, 7350];

  /// Sound is written to the disk after this much, so a dead battery loses little.
  static const _flushMs = 1000;

  Uint8List _rest = Uint8List(0);
  File? _file;
  RandomAccessFile? _out;
  int _micros = 0, _bytes = 0, _flushed = 0;

  /// Of the file that is being written.
  int get ms => _micros ~/ 1000;

  void add(Uint8List data) {
    final all = _rest.isEmpty
        ? data
        : (BytesBuilder(copy: false)
                ..add(_rest)
                ..add(data))
              .takeBytes();
    var at = 0;
    while (true) {
      final frame = _frame(all, at);
      if (frame == null) {
        break;
      }
      if (frame.length == 0) {
        // Not the start of a frame. Look for the next one.
        at++;
        continue;
      }
      if (at + frame.length > all.length) {
        break;
      }
      if (_micros + frame.micros > longest.inMicroseconds) {
        close();
      }
      if (_out == null) {
        _file = next();
        _out = _file!.openSync(mode: FileMode.writeOnly);
      }
      _out!.writeFromSync(all, at, at + frame.length);
      _micros += frame.micros;
      _bytes += frame.length;
      at += frame.length;
    }
    _rest = Uint8List.fromList(Uint8List.sublistView(all, at));
    if (_out != null && ms - _flushed >= _flushMs) {
      _out!.flushSync();
      _flushed = ms;
    }
  }

  void close() {
    final file = _file;
    if (file == null) {
      return;
    }
    _out!
      ..flushSync()
      ..closeSync();
    final (time, size) = (ms, _bytes);
    _file = null;
    _out = null;
    _micros = _bytes = _flushed = 0;
    onFile?.call(file, time, size);
  }

  /// Null when more bytes are needed to say.
  static ({int length, int micros})? _frame(Uint8List all, int at) {
    if (at + 7 > all.length) {
      return null;
    }
    const nothing = (length: 0, micros: 0);
    if (all[at] != 0xff || all[at + 1] & 0xf6 != 0xf0) {
      return nothing;
    }
    final rate = _rates.elementAtOrNull(all[at + 2] >> 2 & 15);
    final length = (all[at + 3] & 3) << 11 | all[at + 4] << 3 | all[at + 5] >> 5;
    if (rate == null || length < 7) {
      return nothing;
    }
    return (length: length, micros: 1024 * ((all[at + 6] & 3) + 1) * 1000000 ~/ rate);
  }

  /// Mends a file that was being written when the app died: only whole frames stay. Null when it holds no sound.
  static ({int ms, int bytes})? mend(File file) {
    if (!file.existsSync()) {
      return null;
    }
    final all = file.readAsBytesSync();
    var at = 0, micros = 0;
    for (
      var frame = _frame(all, 0);
      frame != null && frame.length > 0 && at + frame.length <= all.length;
      frame = _frame(all, at)
    ) {
      at += frame.length;
      micros += frame.micros;
    }
    if (at == 0) {
      return null;
    }
    if (at < all.length) {
      file.openSync(mode: FileMode.append)
        ..truncateSync(at)
        ..closeSync();
    }
    return (ms: micros ~/ 1000, bytes: at);
  }
}
