import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';

import 'client.dart';
import 'overlay.dart';
import 'store.dart';
import 'util.dart';

/// Which network there is, as far as sending cares.
enum Net { none, metered, free }

/// Keeps the copy on this device and the server alike: first it sends what was done here, in the order it was done,
/// then it asks what changed there. Every step can be repeated, so it simply goes on after a lost connection or a
/// restart. The app and its background worker both run one; only one of them works at a time.
class Engine extends ChangeNotifier {
  Engine(this.client, this.store, {required this.net, this.background = false}) {
    client.alone = (work) => _holding('tokens', const Duration(minutes: 2), work);
  }

  final Client client;
  final Store store;
  final Future<Net> Function() net;
  final bool background;

  final String _me = newId();
  bool _closed = false;

  // ---- what the person sees

  /// The log that is being sent now.
  String? sending;
  int sent = 0, total = 0;

  /// There is no network, or nothing answers.
  bool offline = false;

  /// Recordings and photos wait for Wi-Fi, as the person asked.
  bool waitsForWifi = false;
  bool signedOut = false;

  void _tell(void Function() change) {
    if (!_closed) {
      change();
      notifyListeners();
    }
  }

  // ---- when it works

  Future<void>? _running;
  bool _again = false;
  Timer? _timer;
  int _tries = 0, _empty = 0;

  /// Something is new, or the network is back. Calling it often does no harm.
  Future<void> run() async {
    _timer?.cancel();
    if (_closed) {
      return;
    }
    if (_running != null) {
      _again = true;
      return _running;
    }
    return _running = _work().whenComplete(() => _running = null);
  }

  Future<void> _work() async {
    Duration? next;
    try {
      do {
        _again = false;
        if (!store.take('send', _me, _lease)) {
          // The other one is at it.
          next = const Duration(seconds: 15);
          break;
        }
        await _send();
        await pull();
      } while (_again && !_closed);
      _tries = 0;
      _tell(() {
        offline = false;
        signedOut = false;
      });
    } on ApiError catch (error) {
      if (error.signedOut) {
        _tell(() => signedOut = true);
      } else {
        _tries++;
        next = error.retryAfter ?? Duration(seconds: min(300, 3 * pow(2, min(_tries, 7)).toInt()));
        _tell(() => offline = error.code == 'NETWORK');
      }
    } finally {
      if (!_closed) {
        store.give('send', _me);
      }
      _tell(() => sending = null);
    }
    if (!background && !_closed) {
      // While the AI reads a log, its progress is on the screen.
      if (next == null && store.lines(statuses: {'processing'}, limit: 1).isNotEmpty) {
        next = const Duration(seconds: 4);
      }
      // The server holds a change back for two seconds, so a new company looks empty at first.
      if (next == null && _empty < 5 && store.projects(all: true).isEmpty) {
        _empty++;
        next = const Duration(seconds: 2);
      }
      _timer = Timer(next ?? const Duration(minutes: 2), run);
    }
  }

  static const _lease = Duration(seconds: 100);

  Future<void> _holding(String name, Duration time, Future<void> Function() work) async {
    final holder = newId();
    for (var n = 0; !store.take(name, holder, time); n++) {
      if (n > 200) {
        throw ApiError.network();
      }
      await Future<void>.delayed(const Duration(milliseconds: 250));
    }
    try {
      await work();
    } finally {
      if (!_closed) {
        store.give(name, holder);
      }
    }
  }

  @override
  void dispose() {
    _closed = true;
    _timer?.cancel();
    super.dispose();
  }

  // ---- asking what changed

  /// Everything that changed on the server since the last time.
  Future<void> pull() async {
    await _account();
    for (var more = true; more;) {
      final Changes news;
      try {
        news = await client.sync(cursor: store.fact('cursor'));
      } on ApiError catch (error) {
        if (error.code != 'BAD_CURSOR') {
          rethrow;
        }
        store.startAgain();
        continue;
      }
      if (_closed) {
        return;
      }
      if (news.changes.isNotEmpty || news.cursor != store.fact('cursor')) {
        store.apply(news);
      }
      more = news.hasMore;
    }
    store.setFact('synced_at', DateTime.now().toUtc().toIso8601String());
  }

  Future<void> _account() async {
    if (store.fact('settings_waiting') case final String waiting) {
      await client.updateMe(jsonDecode(waiting) as Json);
      if (store.fact('settings_waiting') == waiting) {
        store.setFact('settings_waiting', null);
      }
    }
    final before = store.me?.access.state;
    final me = (await client.me()).json;
    if (!same(me, store.jsonFact('me'))) {
      store.setFact('me', jsonEncode(me));
    }
    if (store.config == null || store.fact('config_day') != dayOf(DateTime.now())) {
      store.setFact('config', jsonEncode((await client.appConfig()).json));
      store.setFact('config_day', dayOf(DateTime.now()));
    }
    if (before != null && before != store.me!.access.state && writable(store.me)) {
      // The plan was renewed: what it stopped may go on.
      for (final change in store.changes().where((one) => _planCodes.contains(one.error?.code))) {
        store.stop(change, null);
      }
      for (final paper in store.papers().where((one) => _planCodes.contains(one.error?.code))) {
        store.stopPaper(paper.id, null);
      }
      _again = true;
    }
  }

  static const _planCodes = {'READ_ONLY', 'SUSPENDED', 'PLATFORM_NOT_ALLOWED'};

  static bool writable(Me? me) => me != null && !const {'read_only', 'suspended'}.contains(me.access.state);

  // ---- sending

  Future<void> _send() async {
    await _sendPapers();
    if (store.changes().isEmpty) {
      return;
    }
    if (store.fact('settings_waiting') != null) {
      // The permission for the AI has to arrive before the log.
      await _account();
    }
    final wifiOnly = store.fact('wifi_only') == '1';
    final free = !wifiOnly || await net() == Net.free;
    var waits = false;
    for (final log in {for (final change in store.changes()) change.log}) {
      if (!free && store.changes(log).any((change) => change.kind == 'upload')) {
        waits = true;
        continue;
      }
      await _sendLog(log);
    }
    if (waitsForWifi != waits) {
      _tell(() => waitsForWifi = waits);
    }
  }

  Future<void> _sendPapers() async {
    for (final paper in store.papers().where((one) => one.error == null)) {
      if (_closed) {
        return;
      }
      if (paper.files.isNotEmpty && store.fact('wifi_only') == '1' && await net() != Net.free) {
        continue;
      }
      store.take('send', _me, _lease);
      try {
        await sendPaper(paper.id);
      } on ApiError catch (error) {
        if (error.passing || error.signedOut) {
          rethrow;
        }
        store.stopPaper(paper.id, error);
      }
    }
  }

  final Map<String, Future<Record?>> _papers = {};

  /// Sends one new record and its files. Asked twice, it is sent once. Null when somebody else sent it already.
  Future<Record?> sendPaper(String id) => _papers[id] ??= _sendPaper(id).whenComplete(() {
    // Not given back, or it would wait for itself.
    _papers.remove(id);
  });

  Future<Record?> _sendPaper(String id) async {
    var paper = store.paper(id);
    if (paper == null) {
      return null;
    }
    Record? answer;
    if (paper.record == null) {
      answer = await client.createRecord(paper.body, key: paper.id);
      if (_closed) {
        return answer;
      }
      store.paperArrived(id, answer.id);
      paper = store.paper(id);
    }
    for (final one in paper?.files ?? const <Json>[]) {
      final bytes = await store.file(one['path'] as String).readAsBytes();
      answer = await client.addRecordFile(
        paper!.record!,
        Attachment(one['name'] as String, bytes),
        key: one['key'] as String,
      );
      if (_closed) {
        return answer;
      }
      store.paperFileArrived(store.paper(id) ?? paper, one);
    }
    store.dropPaper(id);
    store.round.value++;
    return answer;
  }

  Future<void> _sendLog(String log) async {
    final files = [
      for (final change in store.changes(log))
        if (change.kind == 'upload') store.medium(change.target!),
    ].nonNulls;
    _tell(() {
      sending = log;
      sent = 0;
      total = files.fold(0, (sum, one) => sum + one.bytes);
    });
    while (!_closed) {
      final change = store.changes(log).firstOrNull;
      if (change == null || change.error != null) {
        return;
      }
      store.take('send', _me, _lease);
      try {
        await _sendOne(change);
      } on ApiError catch (error) {
        if (error.passing || error.signedOut) {
          rethrow;
        }
        if (_closed || !await _solve(change, error)) {
          return;
        }
      }
    }
  }

  Future<void> _sendOne(Change change) async {
    final (id, body, target) = (change.log, change.body, change.target);
    Json locked([Json more = const {}]) => {...body, ...more, 'lock_version': change.version ?? _versionOf(id)};
    final Log? answer;
    switch (change.kind) {
      case 'create':
        answer = await client.createLog({...body, 'id': id}, key: change.id);
      case 'upload':
        await _upload(change);
        return;
      case 'process':
        answer = await client.processLog(id);
      case 'write':
        answer = await client.writeLog(id);
      case 'delete':
        await client.deleteLog(id);
        store.together(() {
          store.drop(change);
          store.removeLog(id);
        });
        return;
      case 'patch':
        answer = await client.updateLog(id, locked());
      case 'note':
        final before = store.serverLog(id)?['capture_notes'] as String?;
        final after = [?before, body['text'] as String].join('\n');
        answer = await client.updateLog(id, {
          'capture_notes': after.substring(0, min(5000, after.length)),
          'lock_version': _versionOf(id),
        });
      case 'submit':
        answer = await client.submitLog(id, locked());
      case 'approve':
        answer = await client.approveLog(id, locked());
      case 'reopen':
        answer = await client.reopenLog(id, locked());
      case 'return':
        answer = await client.returnLog(id, locked());
      case 'item_add':
        answer = await client.createItem(id, {...body, 'id': target}, key: change.id);
      case 'item_edit':
        answer = await client.updateItem(target!, locked());
      case 'item_delete':
        answer = await client.deleteItem(target!);
      case 'item_order':
        answer = await client.orderItems(id, body);
      case 'media_order':
        answer = await client.orderMedia(id, body);
      case 'photo_edit':
        answer = await client.updatePhoto(target!, locked());
      case 'voice_edit':
        answer = await client.updateVoice(target!, locked());
      case 'photo_delete':
        answer = await client.deletePhoto(target!);
      case 'voice_delete':
        answer = await client.deleteVoice(target!);
      default:
        throw StateError('Unknown change: ${change.kind}');
    }
    _done(change, answer.json);
  }

  int _versionOf(String log) => store.serverLog(log)?['lock_version'] as int? ?? 1;

  /// The server has the change and answered with the log as it is now.
  void _done(Change change, Json log) => store.together(() {
    if (change.kind == 'create' && !store.has(change)) {
      // Deleted here while it was on its way.
      store.putLog(log);
      store.add(change.log, 'delete');
      return;
    }
    final before = store.serverLog(change.log);
    // One step further means that nobody else was in between, so what waits was made on top of what is there now.
    if (before != null && log['lock_version'] == (before['lock_version'] as int) + 1) {
      store.follow(change.log, from: before['lock_version'] as int, to: log['lock_version'] as int);
    }
    if (change.target != null && change.version != null) {
      final version = _find(log, change.target!)?['lock_version'] as int?;
      if (version != null) {
        store.follow(change.log, target: change.target, from: change.version!, to: version);
      }
    }
    store.drop(change);
    store.putLog(log);
  });

  static Json? _find(Json log, String id) => [
    for (final rows in (log['items'] as Json).values) ...(rows as List).cast<Json>(),
    ...(log['photos'] as List).cast<Json>(),
    ...(log['voice_notes'] as List).cast<Json>(),
  ].where((one) => one['id'] == id).firstOrNull;

  // ---- recordings and photos

  Future<void> _upload(Change change) async {
    final media = store.medium(change.target!);
    final file = media == null ? null : store.file(media.path);
    if (media == null || !file!.existsSync()) {
      store.drop(change);
      return;
    }
    final bytes = await file.readAsBytes();
    Upload? upload;
    if (media.upload != null) {
      try {
        upload = await client.upload(media.upload!);
      } on ApiError catch (error) {
        // Unfinished uploads are thrown away after a week. Then it starts again.
        if (!const {'NOT_FOUND', 'GONE'}.contains(error.code)) {
          rethrow;
        }
      }
    }
    if (upload == null) {
      upload = await client.createUpload(
        {
          'log_id': change.log,
          'kind': media.kind,
          'bytes': bytes.length,
          'sha256': sha256Hex(bytes),
          'captured_at': media.at,
          'position': media.position,
        },
        key: '${media.id}:${change.log}:${media.upload ?? 'first'}'.substring(
          0,
          min(100, '${media.id}:${change.log}:${media.upload ?? 'first'}'.length),
        ),
      );
      store.setUpload(media.id, upload.id);
    }
    final before = sent;
    final received = upload.received.toSet();
    for (var n = 1; n <= upload.parts && upload.status == 'open'; n++) {
      if (!received.contains(n)) {
        store.take('send', _me, _lease);
        await client.uploadPart(
          upload.id,
          n,
          Uint8List.sublistView(bytes, (n - 1) * upload.partBytes, min(bytes.length, n * upload.partBytes)),
        );
      }
      if (_closed) {
        return;
      }
      _tell(() => sent = before + min(bytes.length, n * upload!.partBytes));
    }
    final made = await client.completeUpload(upload.id);
    final log = await client.log(change.log);
    // The picture is here already, so it does not have to come back.
    if (made.photo?.id case final String photo) {
      await file.copy(store.file('kept/$photo.jpg').path);
    }
    _done(change, log.json);
    store.removeMedia(media.id);
  }

  // ---- when the server says no

  /// True when the queue of this log may go on: the change is done, not needed, or was brought up to date.
  Future<bool> _solve(Change change, ApiError error) async {
    final (kind, code) = (change.kind, error.code);
    if (kind == 'create' && code == 'LOG_EXISTS' && error.details['log_id'] == change.log) {
      _done(change, (await client.log(change.log)).json);
      return true;
    }
    if (kind == 'process') {
      // Everything has arrived. Why the AI did not start is shown on the log, with the way to write it by hand.
      store.together(() {
        if (code != 'WRONG_STATE') {
          store.setFact('note:${change.log}', jsonEncode(error.toJson()));
        }
        store.drop(change);
      });
      return true;
    }
    if (code == 'NOT_FOUND' && kind.endsWith('_delete') || kind == 'delete' && code == 'NOT_FOUND') {
      store.drop(change);
      return true;
    }
    if (kind == 'delete') {
      // It cannot be deleted any more, so it comes back, with the reason.
      final log = await client.log(change.log);
      store.together(() {
        store.drop(change);
        store.putLog(log.json);
        store.setFact('note:${change.log}', jsonEncode(error.toJson()));
      });
      return true;
    }
    if (kind == 'upload' && code == 'WRONG_CHECKSUM') {
      // Damaged on the way. All parts go again, a few times.
      final tries = (change.base['tries'] as int? ?? 0) + 1;
      store.setUpload(change.target!, null);
      if (tries <= 3) {
        store.revise(change, base: {'tries': tries});
        return true;
      }
    }
    if (kind == 'upload' && code == 'GONE') {
      store.setUpload(change.target!, null);
    }
    if (code == 'LOG_LOCKED' && error.details['status'] == 'processing') {
      // The AI is reading it for somebody else. Later.
      return false;
    }
    if (change.isDecision && code == 'WRONG_STATE') {
      final now = await client.log(change.log);
      if (now.status == change.leadsTo && (kind != 'reopen' || now.revision > (change.base['revision'] as int? ?? 0))) {
        _done(change, now.json);
        return true;
      }
      store.putLog(now.json);
    }
    if (code == 'CONFLICT' && error.details['current'] is Json) {
      return _merge(change, error.details['current'] as Json, error);
    }
    store.stop(change, error);
    return false;
  }

  /// Somebody else changed the same record. Different fields go together; the same field needs the person.
  Future<bool> _merge(Change change, Json current, ApiError error) async {
    final version = current['lock_version'] as int;
    final isLog = change.target == null;
    if (isLog) {
      store.putLog(current);
    }
    if (change.kind == 'note') {
      return true;
    }
    if (change.isDecision) {
      if (same(contentOf(current), change.base['seen'])) {
        store.revise(change, version: version);
        return true;
      }
      store.stop(change, error);
      return false;
    }
    final isRow = change.kind == 'item_edit';
    final theirs = isRow ? current['data'] as Json : current;
    final mine = isRow ? change.body['data'] as Json? ?? const {} : change.body;
    if (clashes(change.base, mine, theirs).isEmpty) {
      store.revise(change, version: version, base: {for (final field in mine.keys) field: theirs[field]});
      return true;
    }
    // Beside the person's own version, the other one is shown.
    store.putLog((await client.log(change.log)).json);
    store.stop(change, error);
    return false;
  }

  // ---- what the person decides

  /// "Mine" of two versions: it is sent again on top of the other one.
  void keepMine(Change change) {
    final current = change.error!.details['current'] as Json? ?? const {};
    if (change.isDecision) {
      // They have seen the newer log now and still want this.
      final log = store.serverLog(change.log)!;
      store.revise(change, version: log['lock_version'] as int, base: {...change.base, 'seen': contentOf(log)});
    } else {
      final theirs = change.kind == 'item_edit' ? current['data'] as Json : current;
      final mine = change.kind == 'item_edit' ? change.body['data'] as Json : change.body;
      store.revise(
        change,
        version: current['lock_version'] as int?,
        base: {for (final field in mine.keys) field: theirs[field]},
      );
    }
    run();
  }

  void keepTheirs(Change change) {
    store.drop(change);
    run();
  }

  /// After the person solved what was in the way.
  void retry([String? log]) {
    for (final change in store.changes(log).where((one) => one.error != null && one.error!.code != 'CONFLICT')) {
      store.stop(change, null);
    }
    if (log == null) {
      for (final paper in store.papers().where((one) => one.error != null)) {
        store.stopPaper(paper.id, null);
      }
    }
    _tries = 0;
    run();
  }

  void addToExisting(Change create) {
    store.moveTo(create.log, create.error!.details['log_id'] as String);
    run();
  }
}
