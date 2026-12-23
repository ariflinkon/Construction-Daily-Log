import 'dart:async';
import 'dart:io';

import 'package:clock/clock.dart';
import 'package:flutter/foundation.dart';
import 'package:sitelog_core/sitelog_core.dart';

import 'phone.dart';

enum Take { idle, starting, recording, paused, saving }

/// Records for one capture. Sound goes to the disk as it comes, so nothing but the last second can be lost.
class Recorder extends ChangeNotifier {
  Recorder(this.mic, this.store, {required this.longest, required this.most});

  final Mic mic;
  final Store store;

  /// Longest length of one file, and how many files one log takes.
  final Duration longest;
  final int most;

  Take state = Take.idle;

  /// Another app or a phone call has the microphone.
  bool interrupted = false;

  /// denied, full, missing or interrupted: a key of `trouble.`
  String? trouble;
  double level = 0;
  String? _capture;
  SoundWriter? _writer;
  StreamSubscription<Uint8List>? _sound;
  StreamSubscription<bool>? _running;
  Completer<void>? _ended;
  Timer? _pulse;
  int _before = 0;
  String? _file;

  bool get busy => state != Take.idle;
  String? get capture => _capture;
  int get ms => _before + (_writer?.ms ?? 0);

  bool _gone = false;

  void _tell(Take next) {
    state = next;
    if (!_gone) {
      notifyListeners();
    }
  }

  Future<void> start(String capture, {required String title, required String text}) async {
    if (busy) {
      return;
    }
    trouble = null;
    interrupted = false;
    _capture = capture;
    _before = 0;
    _tell(Take.starting);
    if (!await mic.allowed()) {
      trouble = 'denied';
      return _tell(Take.idle);
    }
    _writer = SoundWriter(next: _next, longest: longest, onFile: _keep);
    try {
      final sound = await mic.start(title, text);
      _ended = Completer();
      _sound = sound.listen(
        _write,
        onError: (Object _) => _stopped(),
        onDone: () {
          if (_ended?.isCompleted == false) {
            _ended!.complete();
          }
        },
      );
    } on Object {
      trouble = 'missing';
      return _tell(Take.idle);
    }
    _running = mic.running.listen((runs) {
      if (state == Take.recording && !runs) {
        interrupted = true;
        _tell(Take.paused);
      } else if (state == Take.paused && runs) {
        interrupted = false;
        _tell(Take.recording);
      }
    });
    _pulse = Timer.periodic(const Duration(milliseconds: 200), (_) async {
      if (state == Take.recording) {
        level = await mic.level().catchError((Object _) => 0.0);
      } else {
        level = 0;
      }
      if (!_gone) {
        notifyListeners();
      }
    });
    _tell(Take.recording);
  }

  File _next() {
    final id = newId();
    final path = 'media/$id.aac';
    store.addMedia(id: id, log: _capture!, kind: 'voice', path: path, at: clock.now(), ready: false);
    _file = id;
    return store.file(path);
  }

  void _keep(File file, int ms, int bytes) {
    _before += ms;
    // A press by mistake is no recording.
    if (_before < 600) {
      store.removeMedia(_file!);
    } else {
      store.finishMedia(_file!, ms: ms, bytes: bytes);
      if (state == Take.recording && store.media(_capture!, kind: 'voice').length >= most) {
        unawaited(stop());
      }
    }
  }

  void _write(Uint8List sound) {
    try {
      _writer?.add(sound);
    } on FileSystemException {
      trouble = 'full';
      unawaited(stop());
    }
  }

  void _stopped() {
    trouble = 'interrupted';
    unawaited(stop());
  }

  Future<void> pause() async {
    if (state == Take.recording) {
      _tell(Take.paused);
      await mic.pause();
    }
  }

  Future<void> resume() async {
    if (state == Take.paused) {
      interrupted = false;
      await mic.resume();
      _tell(Take.recording);
    }
  }

  Future<void> stop() async {
    if (state != Take.recording && state != Take.paused) {
      return;
    }
    _pulse?.cancel();
    _tell(Take.saving);
    await _running?.cancel();
    try {
      await mic.stop();
      await _ended?.future.timeout(const Duration(seconds: 2), onTimeout: () {});
    } on Object {
      // What has arrived is kept.
    }
    await _sound?.cancel();
    try {
      _writer?.close();
    } on FileSystemException {
      trouble = 'full';
    }
    _writer = null;
    _ended = null;
    level = 0;
    _tell(Take.idle);
  }

  @override
  void dispose() {
    _gone = true;
    unawaited(stop());
    super.dispose();
  }
}

/// Recordings that were running when the app died are closed at their last whole second.
void mendRecordings(Store store) {
  for (final media in store.unfinished()) {
    final found = SoundWriter.mend(store.file(media.path));
    if (found == null || found.ms < 600) {
      store.removeMedia(media.id);
    } else {
      store.finishMedia(media.id, ms: found.ms, bytes: found.bytes);
    }
  }
}
